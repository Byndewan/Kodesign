<?php

namespace App\Support\Errors;

use App\Events\AdminDataChanged;
use App\Mail\TeamNotification;
use App\Models\User;
use App\Realtime\Realtime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Penjaga komponen latar belakang: queue worker, cron (schedule:run), dan Reverb.
 *
 * Bila satu komponen mati > 15 menit, developer diberi tahu lewat email (dikirim langsung, tidak
 * lewat queue karena queue bisa jadi yang mati) dan banner di panel. Saat pulih, dikirim kabar pulih.
 *
 * Dijalankan dari jadwal tiap 5 menit DAN dari request web (maks. sekali per 5 menit) — supaya
 * cron yang mati tetap ketahuan walau jadwal tidak berjalan.
 */
final class ComponentWatch
{
    public const DOWN_AFTER_MINUTES = 15;

    /** Komponen yang sedang mati (dibaca panel untuk banner developer). */
    public const CACHE_DOWN = 'watch:down';

    private const LABELS = [
        'queue' => 'Queue worker',
        'scheduler' => 'Jadwal otomatis (cron)',
        'realtime' => 'Realtime (Reverb)',
    ];

    private const HINTS = [
        'queue' => 'Email ke klien & sinkron Google Sheets tertahan. Restart `php artisan queue:work` (supervisor).',
        'scheduler' => 'Pengingat tagihan, invoice berulang & pembersihan tidak jalan. Cek cron `* * * * * php artisan schedule:run`.',
        'realtime' => 'Notifikasi langsung & chat jatuh ke polling. Restart `php artisan reverb:start` (supervisor).',
    ];

    public static function enabled(): bool
    {
        return (bool) (config('codevas.errors.component_alerts') ?? app()->isProduction());
    }

    /** Dipanggil dari request web: paling sering sekali per 5 menit. */
    public static function tick(): void
    {
        if (self::enabled() && Cache::add('watch:tick', true, now()->addMinutes(5))) {
            rescue(fn () => self::run(), report: false);
        }
    }

    /** @return array<string, array{label: string, since: string, hint: string}> */
    public static function current(): array
    {
        return self::enabled() ? (array) Cache::get(self::CACHE_DOWN, []) : [];
    }

    public static function run(): array
    {
        $down = [];
        foreach (array_keys(self::LABELS) as $key) {
            $since = self::downSince($key);
            if ($since && $since->lte(now()->subMinutes(self::DOWN_AFTER_MINUTES))) {
                $down[$key] = ['label' => self::LABELS[$key], 'since' => $since->toIso8601String(), 'hint' => self::HINTS[$key]];
            }
        }

        $before = (array) Cache::get(self::CACHE_DOWN, []);
        Cache::forever(self::CACHE_DOWN, $down);

        $failed = array_diff_key($down, $before);
        $recovered = array_diff_key($before, $down);

        if ($failed || $recovered) {
            self::notify($failed, $recovered);
        }

        return $down;
    }

    /** Sejak kapan komponen terdeteksi mati (null = sehat / tidak dipakai). */
    private static function downSince(string $key): ?Carbon
    {
        $beat = fn (string $cacheKey) => ($v = Cache::get($cacheKey)) ? Carbon::parse($v) : null;
        $schedulerBeat = $beat(SystemHealth::HEARTBEAT_SCHEDULER);
        $schedulerAlive = $schedulerBeat && $schedulerBeat->gt(now()->subMinutes(3));

        $since = match ($key) {
            'scheduler' => $schedulerAlive ? false : $schedulerBeat,
            'queue' => self::queueDownSince($schedulerAlive, $beat(SystemHealth::HEARTBEAT_QUEUE)),
            'realtime' => Realtime::enabled() && ! self::reverbReachable() ? null : false,
        };

        // false = sehat; null = mati tapi waktu mulainya tidak diketahui → pakai waktu pertama terdeteksi.
        if ($since === false) {
            Cache::forget("watch:first-down:{$key}");

            return null;
        }

        if ($since instanceof Carbon) {
            return $since;
        }

        Cache::add("watch:first-down:{$key}", now()->toIso8601String(), now()->addDays(7));

        return Carbon::parse(Cache::get("watch:first-down:{$key}"));
    }

    private static function queueDownSince(bool $schedulerAlive, ?Carbon $beat): Carbon|false|null
    {
        if (config('queue.default') === 'sync') {
            return false;
        }

        // Job tertua yang masih menunggu: bukti paling kuat worker tidak jalan.
        if (config('queue.default') === 'database') {
            $oldest = DB::table(config('queue.connections.database.table', 'jobs'))->whereNull('reserved_at')->min('available_at');
            if ($oldest && (int) $oldest < now()->subMinutes(self::DOWN_AFTER_MINUTES)->timestamp) {
                return Carbon::createFromTimestamp((int) $oldest);
            }
        }

        // Detak worker dikirim oleh jadwal; hanya bisa dinilai bila cron hidup.
        if (! $schedulerAlive) {
            return false;
        }

        return $beat && $beat->gt(now()->subMinutes(self::DOWN_AFTER_MINUTES)) ? false : ($beat ?? null);
    }

    private static function reverbReachable(): bool
    {
        $host = config('reverb.servers.reverb.host', '127.0.0.1');
        $host = in_array($host, ['0.0.0.0', '::'], true) ? '127.0.0.1' : $host;
        $socket = @fsockopen($host, (int) config('reverb.servers.reverb.port', 8080), $errno, $errstr, 1.0);
        if ($socket) {
            fclose($socket);
        }

        return (bool) $socket;
    }

    private static function notify(array $failed, array $recovered): void
    {
        $lines = [];
        foreach ($failed as $item) {
            $lines[] = "✗ {$item['label']} mati sejak ".Carbon::parse($item['since'])->timezone(config('app.timezone'))->format('d M H:i')." — {$item['hint']}";
        }
        foreach ($recovered as $item) {
            $lines[] = "✓ {$item['label']} sudah berjalan lagi.";
        }

        $title = $failed
            ? 'Komponen sistem mati: '.implode(', ', array_column($failed, 'label'))
            : 'Komponen sistem pulih: '.implode(', ', array_column($recovered, 'label'));

        try {
            Realtime::defer(new AdminDataChanged('errors', $title), 'watch');
        } catch (Throwable) {
            // Reverb bisa jadi yang mati.
        }

        try {
            $emails = User::query()->where('is_developer', true)->where('is_active', true)->pluck('email')->filter()->all();
            foreach ($emails as $email) {
                // sendNow: queue mungkin justru komponen yang mati.
                Mail::to($email)->sendNow(new TeamNotification(
                    $title,
                    $failed ? 'Ada proses latar belakang yang berhenti lebih dari '.self::DOWN_AFTER_MINUTES.' menit.' : 'Proses latar belakang sudah normal kembali.',
                    route('app.developer.index'),
                    implode("\n", $lines),
                ));
            }
        } catch (Throwable $e) {
            Log::error('Gagal mengirim peringatan komponen mati: '.$e->getMessage());
        }

        Log::warning($title);
    }
}
