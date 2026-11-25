<?php

namespace App\Support\Errors;

use App\Models\ClientProject;
use App\Models\ErrorGroup;
use App\Models\ErrorReport;
use App\Realtime\Realtime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pemeriksaan kesehatan untuk Mode Developer. Setiap cek berdiri sendiri: satu yang gagal
 * tidak menggagalkan yang lain. Status: ok | warning | error.
 */
final class SystemHealth
{
    /** Ukuran file terbesar yang diterima aplikasi dari klien (bukti transfer, lampiran). */
    public const APP_MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

    public const HEARTBEAT_SCHEDULER = 'heartbeat:scheduler';

    public const HEARTBEAT_QUEUE = 'heartbeat:queue';

    /** @return list<array{key: string, label: string, status: string, value: string, hint: ?string}> */
    public function checks(): array
    {
        return array_map(fn (callable $check) => $this->safely($check), [
            fn () => $this->database(),
            fn () => $this->queue(),
            fn () => $this->scheduler(),
            fn () => $this->realtime(),
            fn () => $this->mail(),
            fn () => $this->storage(),
            fn () => $this->uploads(),
            fn () => $this->environment(),
            fn () => $this->sheets(),
            fn () => $this->errors(),
        ]);
    }

    /** Ringkasan versi untuk laporan bug. */
    public function versions(): array
    {
        return [
            'PHP' => PHP_VERSION,
            'Laravel' => app()->version(),
            'Lingkungan' => app()->environment(),
            'Commit' => $this->gitCommit() ?? '—',
            'Zona waktu' => config('app.timezone'),
        ];
    }

    // ================================================================ cek

    private function database(): array
    {
        $start = microtime(true);
        DB::select('select 1');
        $ms = (int) round((microtime(true) - $start) * 1000);

        return $this->result('database', 'Database', $ms > 500 ? 'warning' : 'ok', DB::connection()->getDriverName()." · {$ms} ms",
            $ms > 500 ? 'Respons database lambat.' : null);
    }

    private function queue(): array
    {
        $driver = config('queue.default');
        if ($driver === 'sync') {
            return $this->result('queue', 'Queue (email, Sheets)', 'warning', 'sync', 'Email & sinkron dijalankan langsung saat request; halaman bisa terasa lambat. Gunakan QUEUE_CONNECTION=database + worker.');
        }

        $pending = $driver === 'database' ? DB::table(config('queue.connections.database.table', 'jobs'))->count() : null;
        $oldest = $driver === 'database' ? DB::table(config('queue.connections.database.table', 'jobs'))->min('created_at') : null;
        $failed = DB::table(config('queue.failed.table', 'failed_jobs'))->count();
        $beat = $this->heartbeat(self::HEARTBEAT_QUEUE);

        $stuck = $oldest && now()->timestamp - (int) $oldest > 600;
        $status = match (true) {
            $stuck || ($beat === null && $pending) => 'error',
            $beat === null || $beat->lt(now()->subMinutes(15)) || $failed > 0 => 'warning',
            default => 'ok',
        };

        $value = ($pending ?? '?').' antre · '.$failed.' gagal · worker '.($beat ? 'aktif '.$beat->diffForHumans() : 'belum terdeteksi');
        $hint = match (true) {
            $stuck => 'Ada job menunggu > 10 menit: queue worker kemungkinan mati. Jalankan/restart `php artisan queue:work` (supervisor).',
            $beat === null => 'Belum ada tanda worker berjalan. Pastikan `php artisan queue:work` jalan (dan cron schedule:run aktif).',
            $failed > 0 => 'Ada job gagal — cek tab Job gagal.',
            default => null,
        };

        return $this->result('queue', 'Queue (email, Sheets)', $status, $value, $hint);
    }

    private function scheduler(): array
    {
        $beat = $this->heartbeat(self::HEARTBEAT_SCHEDULER);
        $ok = $beat && $beat->gt(now()->subMinutes(3));

        return $this->result('scheduler', 'Jadwal otomatis (cron)', $ok ? 'ok' : 'error',
            $beat ? 'terakhir '.$beat->diffForHumans() : 'belum pernah jalan',
            $ok ? null : 'Pengingat tagihan, invoice berulang & pembersihan tidak jalan. Pasang cron: * * * * * php artisan schedule:run');
    }

    private function realtime(): array
    {
        if (! Realtime::enabled()) {
            return $this->result('realtime', 'Realtime (Reverb)', 'warning', 'nonaktif', 'Notifikasi langsung & chat memakai polling. Isi REVERB_APP_KEY/SECRET untuk mengaktifkan.');
        }

        $host = config('reverb.servers.reverb.host', '127.0.0.1');
        $host = in_array($host, ['0.0.0.0', '::'], true) ? '127.0.0.1' : $host;
        $port = (int) config('reverb.servers.reverb.port', 8080);
        $socket = @fsockopen($host, $port, $errno, $errstr, 1.0);
        if ($socket) {
            fclose($socket);
        }

        return $this->result('realtime', 'Realtime (Reverb)', $socket ? 'ok' : 'error', "{$host}:{$port}",
            $socket ? null : 'Server Reverb tidak bisa dihubungi. Jalankan `php artisan reverb:start` (supervisor).');
    }

    private function mail(): array
    {
        $mailer = (string) config('mail.default');
        $fake = in_array($mailer, ['log', 'array'], true);

        return $this->result('mail', 'Email', $fake ? 'warning' : 'ok', $mailer.' · '.config('mail.from.address'),
            $fake ? 'Email hanya ditulis ke log, tidak benar-benar terkirim ke klien.' : null);
    }

    private function storage(): array
    {
        $path = storage_path();
        $free = @disk_free_space($path);
        $writable = is_writable($path);
        $gb = $free !== false ? round($free / 1073741824, 1) : null;

        $status = match (true) {
            ! $writable || ($gb !== null && $gb < 0.5) => 'error',
            $gb !== null && $gb < 2 => 'warning',
            default => 'ok',
        };

        return $this->result('storage', 'Penyimpanan', $status, ($gb !== null ? "{$gb} GB kosong" : 'tidak diketahui').($writable ? '' : ' · tidak bisa ditulis'),
            $status === 'ok' ? null : (! $writable ? 'Folder storage tidak bisa ditulis — upload & log gagal.' : 'Ruang disk hampir habis.'));
    }

    private function uploads(): array
    {
        $upload = self::bytes((string) ini_get('upload_max_filesize'));
        $post = self::bytes((string) ini_get('post_max_size'));
        $ok = $upload >= self::APP_MAX_UPLOAD_BYTES && $post > self::APP_MAX_UPLOAD_BYTES;

        return $this->result('uploads', 'Batas upload PHP', $ok ? 'ok' : 'error',
            'upload_max_filesize '.ini_get('upload_max_filesize').' · post_max_size '.ini_get('post_max_size'),
            $ok ? null : 'Lebih kecil dari batas aplikasi (10 MB): file klien yang besar akan gagal diunggah. Atur php.ini (lihat README).');
    }

    private function environment(): array
    {
        $production = app()->isProduction();
        $debug = (bool) config('app.debug');
        $https = str_starts_with((string) config('app.url'), 'https://');

        $status = match (true) {
            $production && $debug => 'error',
            $production && ! $https => 'warning',
            default => 'ok',
        };

        return $this->result('environment', 'Konfigurasi aplikasi', $status,
            app()->environment().' · debug '.($debug ? 'ON' : 'off').' · '.config('app.url'),
            match (true) {
                $production && $debug => 'APP_DEBUG harus false di production (detail teknis bisa terlihat pengguna).',
                $production && ! $https => 'APP_URL sebaiknya https.',
                default => null,
            });
    }

    private function sheets(): array
    {
        $failing = ClientProject::query()->whereNotNull('sheet_sync_error')->count();

        return $this->result('sheets', 'Sinkron Google Sheets', $failing ? 'warning' : 'ok',
            $failing ? "{$failing} project gagal sinkron" : 'tidak ada masalah',
            $failing ? 'Buka project terkait untuk melihat pesan error sinkron.' : null);
    }

    private function errors(): array
    {
        $new = ErrorGroup::query()->where('status', 'new')->count();
        $today = ErrorReport::query()->where('created_at', '>=', now()->subDay())->count();

        return $this->result('errors', 'Error aplikasi', $new ? 'warning' : 'ok', "{$new} jenis baru · {$today} kejadian 24 jam",
            $new ? 'Ada error yang belum ditangani — cek tab Error.' : null);
    }

    // ================================================================ util

    private function safely(callable $check): array
    {
        try {
            return $check();
        } catch (Throwable $e) {
            return $this->result('failed', 'Pemeriksaan gagal', 'error', class_basename($e), $e->getMessage());
        }
    }

    private function result(string $key, string $label, string $status, string $value, ?string $hint = null): array
    {
        return compact('key', 'label', 'status', 'value', 'hint');
    }

    private function heartbeat(string $key): ?Carbon
    {
        $value = Cache::get($key);

        return $value ? Carbon::parse($value) : null;
    }

    /** "2M" → 2097152. */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtoupper(substr($value, -1))) {
            'G' => $number * 1073741824,
            'M' => $number * 1048576,
            'K' => $number * 1024,
            default => $number,
        };
    }

    private function gitCommit(): ?string
    {
        $head = base_path('.git/HEAD');
        if (! is_file($head)) {
            return null;
        }

        $ref = trim((string) file_get_contents($head));
        if (str_starts_with($ref, 'ref: ')) {
            $file = base_path('.git/'.substr($ref, 5));
            $ref = is_file($file) ? trim((string) file_get_contents($file)) : null;
        }

        return $ref ? substr($ref, 0, 7) : null;
    }
}
