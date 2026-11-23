<?php

use App\Services\Settings;
use App\Support\Locales;
use Illuminate\Support\Str;

if (! function_exists('settings')) {
    function settings(?string $path = null, mixed $default = null): mixed
    {
        $settings = app(Settings::class);

        return $path === null ? $settings : $settings->get($path, $default);
    }
}

if (! function_exists('upload_url')) {
    /** URL publik untuk file di disk uploads. */
    function upload_url(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return asset('uploads/'.ltrim($path, '/'));
    }
}

if (! function_exists('initials')) {
    function initials(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // Abaikan "kata" yang bukan huruf/angka (mis. tanda "—").
        $words = array_values(array_filter($words, fn ($w) => preg_match('/^[\p{L}\p{N}]/u', $w) === 1));
        $letters = array_map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2));

        return implode('', $letters) ?: '•';
    }
}

if (! function_exists('localized_url')) {
    /** URL halaman yang sama dalam bahasa lain (untuk language switcher & hreflang). */
    function localized_url(string $locale): string
    {
        $route = request()->route();

        if ($route && $route->getName() && in_array('locale', $route->parameterNames(), true)) {
            $parameters = array_merge($route->originalParameters(), ['locale' => $locale]);
            $url = route($route->getName(), $parameters);
            $query = request()->getQueryString();

            return $query ? "{$url}?{$query}" : $url;
        }

        return route('home', ['locale' => $locale]);
    }
}

if (! function_exists('nav_url')) {
    /**
     * Ubah link dari CMS menjadi URL lengkap:
     *  "#about"    → /{locale}#about (di halaman lain) atau #about (di Home)
     *  "/projects" → /{locale}/projects
     *  "https://"  → apa adanya
     */
    function nav_url(?string $url): string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return '#';
        }

        if (str_starts_with($url, '#')) {
            return request()->routeIs('home') ? $url : route('home').$url;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $path = ltrim($url, '/');
            $first = Str::before($path, '/');

            if (Locales::isSupported($first) || $path === '') {
                return url($path === '' ? route('home') : $url);
            }

            return url(Locales::current().'/'.$path);
        }

        return $url;
    }
}

if (! function_exists('is_external_url')) {
    function is_external_url(?string $url): bool
    {
        return is_string($url) && preg_match('#^https?://#i', $url) === 1
            && ! str_starts_with($url, rtrim(url('/'), '/'));
    }
}

if (! function_exists('highlight_text')) {
    /** Escape judul lalu bungkus kata highlight dengan <span class="text-accent">. */
    function highlight_text(?string $text, ?string $highlight): string
    {
        $escaped = e((string) $text);

        if (! filled($highlight)) {
            return $escaped;
        }

        $needle = e($highlight);
        $position = mb_stripos($escaped, $needle);

        if ($position === false) {
            return $escaped;
        }

        $match = mb_substr($escaped, $position, mb_strlen($needle));

        return mb_substr($escaped, 0, $position)
            .'<span class="text-accent">'.$match.'</span>'
            .mb_substr($escaped, $position + mb_strlen($needle));
    }
}
