<?php

namespace App\Support\Errors;

use App\Exceptions\BrowserError;
use App\Models\Client;
use App\Models\ErrorGroup;
use App\Models\ErrorReport;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use WeakMap;

/**
 * Mencatat error teknis & memberinya kode referensi (mis. ERR-2611-7KQ3P).
 *
 * Pengguna hanya melihat kodenya; detail (pesan, lokasi kode, siapa, data yang dikirim, jejak)
 * tersimpan di tabel error_reports untuk Mode Developer. Tidak pernah melempar exception:
 * bila database ikut bermasalah, kode tetap ditulis ke file log.
 */
final class ErrorReporter
{
    /** Tanpa huruf/angka yang mirip (0/O, 1/I/L, U/V) agar mudah dibaca & diketik ulang. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTWXYZ';

    /**
     * Setiap kejadian disimpan lengkap. Hanya bila satu jenis error meledak di atas batas ini per jam
     * (mis. loop atau serangan), kejadian berikutnya tidak disimpan per baris: jumlahnya tetap dihitung
     * dan kodenya tetap tertulis di file log, agar database tidak penuh.
     */
    public const HOURLY_ROW_LIMIT = 1000;

    /** Parameter URL yang tidak boleh ikut tersimpan / terkirim (link bertanda tangan, token reset, dll.). */
    private const SENSITIVE_QUERY = '/^(signature|expires|token|hash|key|code|state|password|secret|otp)$/i';

    private const SENSITIVE = '/pass|token|secret|signature|hash|card|cvv|otp|authorization|api_?key|private/i';

    /** @var WeakMap<Throwable, string> */
    private WeakMap $codes;

    private bool $capturing = false;

    /** Nama job queue yang sedang diproses (diisi lewat Queue::before). */
    private ?string $job = null;

    public function setJob(?string $job): void
    {
        $this->job = $job;
    }

    public function __construct()
    {
        $this->codes = new WeakMap;
    }

    public static function newCode(): string
    {
        $suffix = '';
        for ($i = 0; $i < 5; $i++) {
            $suffix .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return 'ERR-'.now()->format('ym').'-'.$suffix;
    }

    /** Pola kode referensi (dipakai untuk pencarian di Mode Developer). */
    public static function looksLikeCode(string $value): bool
    {
        return (bool) preg_match('/^ERR-\d{4}-['.self::ALPHABET.']{5}$/', strtoupper(trim($value)));
    }

    public function codeFor(Throwable $e): ?string
    {
        return $this->codes[$e] ?? null;
    }

    /** Catat error (sekali per exception) dan kembalikan kodenya. */
    public function capture(Throwable $e, ?string $area = null, array $context = []): string
    {
        if (isset($this->codes[$e])) {
            return $this->codes[$e];
        }

        $code = self::newCode();
        $this->codes[$e] = $code;

        // Error yang terjadi SAAT mencatat error tidak dicatat lagi (mencegah perulangan).
        if ($this->capturing) {
            return $code;
        }

        $this->capturing = true;

        try {
            $this->store($e, $code, $area ?? self::detectArea(), $context);
        } catch (Throwable $failure) {
            try {
                Log::error("Error {$code} tidak bisa disimpan ke database: ".$failure->getMessage(), [
                    'error_code' => $code,
                    'original' => get_class($e).': '.$e->getMessage(),
                ]);
            } catch (Throwable) {
                // Log pun gagal: tidak ada lagi yang bisa dilakukan; pengguna tetap mendapat kode.
            }
        } finally {
            $this->capturing = false;
        }

        return $code;
    }

    /** Request web yang sedang diproses (null untuk perintah console & queue worker). */
    public static function httpRequest(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = app('request');

        // Di console tetap ada objek Request, tapi tanpa rute.
        return ! app()->runningInConsole() || $request->route() ? $request : null;
    }

    /**
     * URL tanpa rahasia: parameter seperti signature/token disensor dan potongan path panjang
     * (token link penawaran, reset password, dll.) disingkat. Aman untuk disimpan & dibagikan.
     */
    public static function safeUrl(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return '[url tidak valid]';
        }

        $path = (string) preg_replace_callback('#(?<=/)[A-Za-z0-9_\-.]{32,}#', fn ($m) => substr($m[0], 0, 4).'…', $parts['path'] ?? '');

        $query = '';
        if (filled($parts['query'] ?? null)) {
            parse_str($parts['query'], $params);
            foreach ($params as $key => $value) {
                if (preg_match(self::SENSITIVE_QUERY, (string) $key) || preg_match(self::SENSITIVE, (string) $key)) {
                    $params[$key] = 'disensor';
                }
            }
            $query = '?'.http_build_query($params);
        }

        $origin = isset($parts['host'])
            ? ($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
            : '';

        return $origin.$path.$query;
    }

    /** portal | app | public | queue | console — dari URL atau jenis proses. */
    public static function detectArea(?Request $request = null): string
    {
        $request ??= self::httpRequest();

        if (! $request) {
            $argv = implode(' ', (array) ($_SERVER['argv'] ?? []));

            return str_contains($argv, 'queue:') || str_contains($argv, 'horizon') ? 'queue' : 'console';
        }

        return self::areaForPath($request->path());
    }

    /** Area dari path URL (dipakai juga untuk error yang dilaporkan browser). */
    public static function areaForPath(string $path): string
    {
        $path = trim($path, '/');

        return match (true) {
            Str::is(['portal', 'portal/*'], $path) => 'portal',
            Str::is(['app', 'app/*', 'admin', 'admin/*', 'broadcasting/*'], $path) => 'app',
            default => 'public',
        };
    }

    // ================================================================ penyimpanan

    private function store(Throwable $e, string $code, string $area, array $context): void
    {
        $browser = $e instanceof BrowserError ? $e : null;
        [$file, $line] = $browser ? [Str::limit($browser->source, 250, ''), $browser->sourceLine] : $this->origin($e);
        $exception = $browser ? $browser->label() : get_class($e);
        // Error browser tanpa lokasi (mis. promise yang ditolak) dikelompokkan berdasarkan pesannya.
        $fingerprint = hash('sha256', $exception.'|'.$file.'|'.$line.($browser && ! $line ? '|'.Str::limit($e->getMessage(), 200, '') : ''));
        $now = now();

        $group = ErrorGroup::query()->firstWhere('fingerprint', $fingerprint);
        $isNew = $group === null;

        if ($isNew) {
            try {
                $group = ErrorGroup::query()->create([
                    'fingerprint' => $fingerprint,
                    'area' => $area,
                    'exception' => $exception,
                    'message' => Str::limit($e->getMessage(), 2000, '…'),
                    'file' => $file,
                    'line' => $line,
                    'occurrences' => 0,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                    'status' => 'new',
                ]);
            } catch (UniqueConstraintViolationException) {
                // Proses lain baru saja membuat grup yang sama.
                $group = ErrorGroup::query()->where('fingerprint', $fingerprint)->firstOrFail();
                $isNew = false;
            }
        }

        // Error yang sudah ditandai selesai muncul lagi → kembali "Baru" & developer diberi tahu.
        $regressed = ! $isNew && $group->status === 'resolved';
        // Jenis error lama yang baru pertama kali dialami klien/pengunjung → developer tetap diberi tahu.
        $firstClientHit = ! $isNew && in_array($area, DeveloperAlerts::CLIENT_FACING, true)
            && ! ErrorReport::query()->where('error_group_id', $group->id)->whereIn('area', DeveloperAlerts::CLIENT_FACING)->exists();
        $flooded = ! $isNew && ErrorReport::query()->where('error_group_id', $group->id)
            ->where('created_at', '>=', $now->copy()->subHour())->count() >= self::HOURLY_ROW_LIMIT;

        $group->forceFill([
            'occurrences' => $group->occurrences + 1,
            'last_seen_at' => $now,
            'message' => Str::limit($e->getMessage(), 2000, '…'),
        ] + ($regressed ? ['status' => 'new', 'resolved_at' => null, 'resolved_by' => null] : []))->save();

        if ($flooded) {
            Log::warning("Error {$code} tidak disimpan per baris: jenis error #{$group->id} sudah lebih dari ".self::HOURLY_ROW_LIMIT.' kejadian dalam 1 jam.', [
                'error_code' => $code,
                'error_group' => $group->id,
            ]);

            return;
        }

        $request = self::httpRequest();
        [$actorType, $actorId, $actorName] = $this->actor($request);

        ErrorReport::query()->create([
            'error_group_id' => $group->id,
            'code' => $code,
            'area' => $area,
            'status' => $context['status'] ?? null,
            'method' => $browser ? null : $request?->method(),
            'url' => $browser
                ? Str::limit(self::safeUrl($browser->pageUrl), 2000, '')
                : ($request ? Str::limit(self::safeUrl($request->fullUrl()), 2000, '') : null),
            'route' => $browser ? null : $request?->route()?->getName(),
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 490, '') : null,
            'input' => $request && ! $browser ? $this->input($request) : null,
            'context' => array_filter([
                'job' => $this->job,
                'locale' => app()->getLocale(),
                'previous' => $browser ? null : $this->previousChain($e),
                'browser' => $browser ? ['kind' => $browser->kind, 'source' => $browser->source.':'.$browser->sourceLine] : null,
            ] + $context),
            'trace' => $browser
                ? Str::limit($exception.': '.$e->getMessage()."\n".$browser->source.':'.$browser->sourceLine."\n\n".($browser->stack ?? '(tanpa stack)'), 30000, "\n…")
                : $this->trace($e),
            'created_at' => $now,
        ]);

        if ($isNew || $regressed) {
            DeveloperAlerts::newError($group, $area, $code, $regressed);
        } elseif ($firstClientHit) {
            DeveloperAlerts::firstClientHit($group, $area, $code);
        }
    }

    /** Lokasi kode milik aplikasi (bukan vendor) agar error yang sama terkelompok rapi. */
    private function origin(Throwable $e): array
    {
        $candidates = [['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()];

        foreach ($candidates as $frame) {
            $path = $frame['file'] ?? null;
            if ($path && ! str_contains(str_replace('\\', '/', $path), '/vendor/')) {
                return [$this->relative($path), (int) ($frame['line'] ?? 0)];
            }
        }

        return [$this->relative($e->getFile()), $e->getLine()];
    }

    private function relative(string $path): string
    {
        $base = str_replace('\\', '/', base_path()).'/';

        return Str::after(str_replace('\\', '/', $path), $base);
    }

    /** @return array{0: ?string, 1: ?int, 2: ?string} */
    private function actor(?Request $request): array
    {
        if (! $request) {
            return [null, null, null];
        }

        try {
            $user = $request->user('web') ?? $request->user('client');
        } catch (Throwable) {
            return [null, null, null];
        }

        return match (true) {
            $user instanceof User => ['user', $user->id, $user->name],
            $user instanceof Client => ['client', $user->id, $user->name],
            default => [null, null, null],
        };
    }

    /** Data yang dikirim pengguna, dengan password/token disensor dan teks panjang dipotong. */
    private function input(Request $request): ?array
    {
        $data = $this->sanitize($request->except(array_keys($request->allFiles())));

        $files = [];
        $uploads = $request->allFiles();
        array_walk_recursive($uploads, function ($file, $key) use (&$files) {
            if ($file instanceof UploadedFile) {
                $files[] = ['field' => (string) $key, 'name' => $file->getClientOriginalName(), 'size' => $file->getSize(), 'mime' => $file->getClientMimeType()];
            }
        });
        if ($files) {
            $data['_files'] = $files;
        }

        if (! $data) {
            return null;
        }

        return strlen((string) json_encode($data)) > 8000 ? ['_truncated' => true, '_keys' => array_keys($data)] : $data;
    }

    private function sanitize(array $data, int $depth = 0): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE, $key)) {
                $clean[$key] = '[disensor]';
            } elseif (is_array($value)) {
                $clean[$key] = $depth >= 3 ? '[…]' : $this->sanitize($value, $depth + 1);
            } elseif (is_string($value)) {
                $clean[$key] = Str::limit($value, 500, '…');
            } else {
                $clean[$key] = is_scalar($value) || $value === null ? $value : get_debug_type($value);
            }
        }

        return $clean;
    }

    private function trace(Throwable $e): string
    {
        $text = get_class($e).': '.$e->getMessage()."\n".$this->relative($e->getFile()).':'.$e->getLine()."\n\n".$e->getTraceAsString();

        return Str::limit(str_replace(str_replace('/', DIRECTORY_SEPARATOR, base_path()).DIRECTORY_SEPARATOR, '', $text), 30000, "\n…");
    }

    private function previousChain(Throwable $e): ?array
    {
        $chain = [];
        for ($p = $e->getPrevious(); $p && count($chain) < 3; $p = $p->getPrevious()) {
            $chain[] = get_class($p).': '.Str::limit($p->getMessage(), 500).' ('.$this->relative($p->getFile()).':'.$p->getLine().')';
        }

        return $chain ?: null;
    }
}
