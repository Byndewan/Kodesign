<?php

namespace App\Realtime;

use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Pintu tunggal untuk fitur realtime (Laravel Reverb).
 *
 * Prinsip: realtime adalah "bonus". Jika server WebSocket mati/tidak dikonfigurasi,
 * semua aksi (simpan konten, kirim chat) tetap berhasil — browser beralih ke polling.
 */
class Realtime
{
    public const PRESENCE_CHANNEL = 'online';

    public const SITE_CHANNEL = 'site-updates';

    public static function enabled(): bool
    {
        return config('broadcasting.default') === 'reverb'
            && filled(config('broadcasting.connections.reverb.key'))
            && filled(config('broadcasting.connections.reverb.secret'));
    }

    /** Kirim event sekarang. Error koneksi dicatat, tidak dilempar. */
    public static function dispatch(object $event): void
    {
        if (! static::enabled()) {
            return;
        }

        try {
            app(BroadcastFactory::class)->queue($event);
        } catch (Throwable $e) {
            Log::warning('Realtime broadcast gagal: '.$e->getMessage(), ['event' => $event::class]);
        }
    }

    /**
     * Kirim event setelah response terkirim, hanya sekali per jenis event per request
     * (mis. 5 perubahan dalam satu request → 1 notifikasi "konten berubah").
     * Memakai defer() Laravel: per-request, dan callback bernama sama saling menggantikan.
     */
    public static function defer(object $event, ?string $key = null): void
    {
        defer(fn () => static::dispatch($event), 'realtime:'.($key ?? $event::class));
    }

    /** Konfigurasi koneksi untuk browser (null bila realtime nonaktif). */
    public static function clientConfig(): ?array
    {
        if (! static::enabled()) {
            return null;
        }

        $config = config('kodesign.realtime');
        $scheme = $config['scheme'] ?: 'https';

        return [
            // Key publik harus sama dengan yang dipakai server untuk menandatangani channel.
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => $config['host'] ?: request()->getHost(),
            'port' => $config['port'] ?: ($scheme === 'https' ? 443 : 80),
            'tls' => $scheme === 'https',
            'presence' => static::PRESENCE_CHANNEL,
            'site' => static::SITE_CHANNEL,
        ];
    }

    /**
     * ID anggota presence channel yang sedang online (di-cache singkat).
     *
     * @return list<string>
     */
    public static function onlineMembers(): array
    {
        if (! static::enabled()) {
            return [];
        }

        return Cache::remember('realtime.presence', 10, function () {
            try {
                $response = Broadcast::driver('reverb')->getPusher()->get('/channels/presence-'.static::PRESENCE_CHANNEL.'/users');
                $users = json_decode(json_encode($response), true)['users'] ?? [];

                return array_values(array_filter(array_map(fn ($u) => (string) ($u['id'] ?? ''), $users)));
            } catch (Throwable $e) {
                Log::info('Tidak bisa membaca presence: '.$e->getMessage());

                return [];
            }
        });
    }

    public static function adminOnline(): bool
    {
        foreach (static::onlineMembers() as $id) {
            if (str_starts_with($id, 'admin-')) {
                return true;
            }
        }

        return false;
    }

    public static function visitorOnline(string $visitorId): bool
    {
        return in_array('v-'.$visitorId, static::onlineMembers(), true);
    }
}
