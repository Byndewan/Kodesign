<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache HTML hasil render (section, header, footer) yang otomatis basi saat konten berubah.
 *
 * Setiap perubahan konten menaikkan "versi konten"; kunci cache memuat versi itu,
 * sehingga cache lama otomatis tidak terpakai lagi (tanpa perlu menghapus satu per satu).
 * Didaftarkan sebagai scoped singleton → versi dibaca sekali per request (aman untuk Octane).
 */
class ContentCache
{
    public const VERSION_KEY = 'content.version';

    protected ?string $version = null;

    public function version(): string
    {
        return $this->version ??= (string) Cache::rememberForever(self::VERSION_KEY, fn () => (string) hrtime(true));
    }

    /** Tandai semua cache konten sebagai basi. */
    public function bump(): void
    {
        Cache::forever(self::VERSION_KEY, (string) hrtime(true));
        $this->version = null;
    }

    public function remember(string $key, Closure $callback): string
    {
        return Cache::remember('html.'.$this->version().'.'.md5($key), now()->addDay(), $callback);
    }

    /**
     * Cache bagian layout per halaman + bahasa. Query string tak dikenal → tidak di-cache
     * (mencegah cache dipenuhi URL acak).
     */
    public function rememberForPage(string $name, Closure $callback): string
    {
        $request = request();
        $query = $request->query();

        if (array_diff(array_keys($query), ['status', 'page']) !== [] || array_filter($query, fn ($v) => ! is_string($v) || strlen($v) > 20)) {
            return $callback();
        }

        ksort($query);

        return $this->remember(
            implode('|', [$name, app()->getLocale(), $request->getSchemeAndHttpHost(), $request->path(), http_build_query($query)]),
            $callback,
        );
    }

    public static function instance(): self
    {
        return app(self::class);
    }
}
