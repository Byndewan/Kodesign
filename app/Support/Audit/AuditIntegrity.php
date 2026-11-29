<?php

namespace App\Support\Audit;

use App\Mail\TeamNotification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pengecekan rantai hash audit log. Hasil terakhir disimpan di cache (dipakai halaman Audit log &
 * Kesehatan sistem). Bila rantai putus, founder & developer diberi tahu sekali.
 */
final class AuditIntegrity
{
    private const CACHE = 'audit:integrity';

    /** @return array{ok: bool, checked: int, broken_at: ?int, last_id: int, at: string} */
    public static function check(bool $full = false): array
    {
        $previous = Cache::get(self::CACHE);

        // Bertahap: lanjutkan dari baris terakhir yang sudah terbukti utuh (cepat untuk tabel besar).
        $from = ! $full && $previous && $previous['ok'] ? $previous['last_id'] + 1 : 0;
        $result = Audit::verify($from);

        $state = [
            'ok' => $result['ok'],
            'checked' => $result['checked'] + ($from > 0 ? (int) $previous['checked'] : 0),
            'broken_at' => $result['broken_at'],
            'last_id' => (int) DB::table('audit_logs')->max('id'),
            'at' => now()->toIso8601String(),
        ];
        Cache::forever(self::CACHE, $state);

        if (! $state['ok'] && ($previous['broken_at'] ?? null) !== $state['broken_at']) {
            self::alert($state['broken_at']);
        }

        return $state;
    }

    public static function last(): ?array
    {
        return Cache::get(self::CACHE);
    }

    private static function alert(?int $id): void
    {
        Log::critical("Rantai audit log PUTUS di baris #{$id}: ada catatan yang diubah/dihapus langsung di database.");

        try {
            $emails = User::query()->where('is_active', true)
                ->where(fn ($q) => $q->where('role', 'founder')->orWhere('is_developer', true))
                ->pluck('email')->filter()->unique();
            foreach ($emails as $email) {
                Mail::to($email)->sendNow(new TeamNotification(
                    'PERINGATAN: audit log diubah di luar aplikasi',
                    "Rantai pengaman audit log putus di catatan #{$id}. Artinya ada catatan yang diubah atau dihapus langsung di database (bukan lewat aplikasi). Segera periksa siapa yang punya akses ke server/database.",
                    route('app.audit.index'),
                ));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
