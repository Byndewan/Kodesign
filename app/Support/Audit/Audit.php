<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Audit log keamanan: siapa mengubah apa (sebelum → sesudah), dari IP mana, kapan.
 *
 * - Ditulis SETELAH transaksi database berhasil (perubahan yang dibatalkan tidak tercatat).
 * - Setiap baris memuat hash baris sebelumnya ("rantai hash"): baris yang diubah/dihapus langsung
 *   di database membuat rantai putus dan terdeteksi oleh verify().
 * - Password/token tidak pernah dicatat nilainya. Pencatatan tidak pernah menggagalkan aksi utama.
 */
final class Audit
{
    /** Nilai field seperti ini tidak disimpan, hanya ditandai "diubah". */
    private const SECRET = '/pass|token|secret|remember|refresh|api_?key|otp|signature/i';

    public const AREAS = [
        'billing' => 'Tagihan',
        'accounting' => 'Pembukuan',
        'profit' => 'Bagi hasil',
        'tax' => 'Pajak',
        'team' => 'Tim',
        'security' => 'Keamanan',
        'data' => 'Data klien & project',
        'settings' => 'Pengaturan',
        'integration' => 'Integrasi',
        'backup' => 'Backup',
    ];

    private const VERBS = [
        'created' => 'dibuat',
        'updated' => 'diubah',
        'deleted' => 'dihapus',
        'trashed' => 'dipindah ke tempat sampah',
        'restored' => 'dipulihkan',
        'force_deleted' => 'dihapus permanen',
    ];

    /** Label aksi khusus (bukan perubahan model). */
    private const ACTIONS = [
        'auth.login' => 'Login berhasil',
        'auth.failed' => 'Login gagal',
        'auth.lockout' => 'Login diblokir (terlalu banyak percobaan)',
        'view_as.started' => 'Mulai “Lihat sebagai klien”',
        'view_as.ended' => 'Selesai “Lihat sebagai klien”',
        'backup.requested' => 'Backup manual diminta',
        'backup.connected' => 'Akun Google backup dihubungkan',
        'backup.disconnected' => 'Akun Google backup diputus',
        'backup.restored' => 'Data dipulihkan dari backup',
        'audit.verified' => 'Rantai audit log dicek',
    ];

    private static bool $disabled = false;

    /** Matikan sementara (mis. seeder / pemulihan backup). */
    public static function withoutAuditing(callable $callback): mixed
    {
        $previous = self::$disabled;
        self::$disabled = true;

        try {
            return $callback();
        } finally {
            self::$disabled = $previous;
        }
    }

    /**
     * Catat satu kejadian.
     *
     * @param  array<string, array{old: mixed, new: mixed}>|null  $changes
     */
    public static function record(string $action, string $area, ?Model $subject = null, ?string $label = null, ?array $changes = null, array $meta = []): void
    {
        if (self::$disabled) {
            return;
        }

        try {
            [$actorType, $actorId, $actorName] = self::actor();
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

            $row = [
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_name' => $actorName ? Str::limit($actorName, 145, '') : null,
                'area' => $area,
                'action' => $action,
                'subject_type' => $subject ? self::subjectType($subject) : null,
                'subject_id' => $subject?->getKey(),
                'subject_label' => $label !== null ? Str::limit($label, 195, '…') : null,
                'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                'ip' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 490, '') : null,
            ];

            // Ditulis setelah transaksi selesai: aksi yang dibatalkan (rollback) tidak tercatat,
            // dan urutan rantai hash tidak tercampur transaksi lain yang belum selesai.
            DB::afterCommit(fn () => self::append($row));
        } catch (Throwable $e) {
            Log::error('Audit log gagal dicatat: '.$e->getMessage(), ['action' => $action]);
        }
    }

    private static function append(array $row): void
    {
        try {
            Cache::lock('audit-chain', 10)->block(5, function () use ($row) {
                $prev = DB::table('audit_logs')->orderByDesc('id')->value('hash') ?? str_repeat('0', 64);
                $row['created_at'] = now()->format('Y-m-d H:i:s.u');
                $row['prev_hash'] = $prev;
                $row['hash'] = self::hash($row);

                DB::table('audit_logs')->insert($row);
            });
        } catch (Throwable $e) {
            Log::error('Audit log gagal ditulis: '.$e->getMessage(), ['action' => $row['action'] ?? null]);
        }
    }

    /** Hash satu baris dari nilai mentahnya (persis seperti tersimpan di database). */
    public static function hash(array $row): string
    {
        $fields = ['prev_hash', 'created_at', 'actor_type', 'actor_id', 'actor_name', 'area', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'meta', 'ip', 'user_agent'];

        $payload = implode("\x1f", array_map(fn ($f) => $f === 'created_at'
            ? substr((string) ($row[$f] ?? ''), 0, 19).'.'.str_pad(substr(explode('.', (string) ($row[$f] ?? '').'.')[1], 0, 6), 6, '0')
            : (string) ($row[$f] ?? ''), $fields));

        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    /**
     * Cek rantai hash dari awal (atau dari baris $fromId).
     *
     * @return array{ok: bool, checked: int, broken_at: ?int}
     */
    public static function verify(int $fromId = 0): array
    {
        $prev = $fromId > 0 ? DB::table('audit_logs')->where('id', '<', $fromId)->orderByDesc('id')->value('hash') : null;
        $prev ??= str_repeat('0', 64);
        $checked = 0;

        foreach (DB::table('audit_logs')->where('id', '>=', $fromId)->orderBy('id')->cursor() as $row) {
            $row = (array) $row;
            if (! hash_equals($prev, (string) $row['prev_hash']) || ! hash_equals(self::hash($row), (string) $row['hash'])) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => (int) $row['id']];
            }
            $prev = $row['hash'];
            $checked++;
        }

        return ['ok' => true, 'checked' => $checked, 'broken_at' => null];
    }

    // ================================================================ pembantu

    /** Nama tipe subjek: alias morph map bila ada, selain itu nama class (morph map aplikasi bersifat ketat). */
    public static function subjectType(Model $model): string
    {
        $alias = array_search($model::class, Relation::morphMap(), true);

        return Str::limit($alias !== false ? (string) $alias : Str::snake(class_basename($model)), 80, '');
    }

    /** @return array{0: string, 1: ?int, 2: ?string} */
    private static function actor(): array
    {
        $user = rescue(fn () => auth('web')->user(), null, false);
        if ($user instanceof User) {
            return ['user', $user->id, $user->name];
        }

        $client = rescue(fn () => auth('client')->user(), null, false);
        if ($client instanceof Client) {
            return ['client', $client->id, $client->name];
        }

        return ['system', null, app()->runningInConsole() ? 'Sistem (otomatis)' : 'Tamu'];
    }

    /**
     * Selisih atribut: {field: {old, new}}. Field rahasia tidak disimpan nilainya; array (mis. isi
     * pengaturan atau item invoice) dibandingkan per kunci.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(array $old, array $new, array $ignore = []): array
    {
        $ignore = array_merge(['created_at', 'updated_at', 'deleted_at'], $ignore);
        $changes = [];

        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            if (in_array($key, $ignore, true)) {
                continue;
            }

            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;

            if (is_array($before) || is_array($after)) {
                foreach (self::diff(self::flatten((array) $before), self::flatten((array) $after)) as $sub => $change) {
                    $changes["{$key}.{$sub}"] = $change;
                }

                continue;
            }

            if (self::normalize($before) === self::normalize($after)) {
                continue;
            }

            $changes[$key] = preg_match(self::SECRET, (string) $key)
                ? ['old' => $before === null ? null : '••••', 'new' => $after === null ? null : '•••• (diubah)']
                : ['old' => self::short($before), 'new' => self::short($after)];
        }

        return $changes;
    }

    private static function flatten(array $value, string $prefix = ''): array
    {
        $out = [];
        foreach ($value as $key => $item) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_array($item) && $item !== []) {
                $out += self::flatten($item, $path);
            } else {
                $out[$path] = $item;
            }
        }

        return $out;
    }

    private static function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    }

    private static function short(mixed $value): mixed
    {
        $value = $value instanceof \BackedEnum ? $value->value : $value;
        $value = $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : $value;

        return is_string($value) ? Str::limit($value, 500, '…') : $value;
    }

    // ================================================================ label untuk tampilan

    public static function label(AuditLog $log): string
    {
        if (isset(self::ACTIONS[$log->action])) {
            return self::ACTIONS[$log->action];
        }

        [$type, $verb] = array_pad(explode('.', $log->action, 2), 2, '');
        $subject = AuditSubjects::label($type);

        return trim($subject.' '.(self::VERBS[$verb] ?? $verb));
    }
}
