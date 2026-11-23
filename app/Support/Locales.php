<?php

namespace App\Support;

use Illuminate\Http\Request;

class Locales
{
    /** @return array<string, string> kode => nama */
    public static function all(): array
    {
        return config('kodesign.locales', ['id' => 'Indonesia']);
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(static::all());
    }

    public static function default(): string
    {
        $default = config('kodesign.default_locale');

        return static::isSupported($default) ? $default : static::codes()[0];
    }

    public static function isSupported(?string $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, static::all());
    }

    public static function current(): string
    {
        $locale = app()->getLocale();

        return static::isSupported($locale) ? $locale : static::default();
    }

    /** Regex untuk constraint route {locale}. */
    public static function pattern(): string
    {
        return implode('|', array_map('preg_quote', static::codes()));
    }

    /**
     * Ambil teks dari array terjemahan, dengan fallback:
     * locale diminta → bahasa default → bahasa lain yang terisi.
     */
    public static function pick(mixed $translations, ?string $locale = null, bool $useFallback = true): string
    {
        if (is_string($translations)) {
            return $translations;
        }

        if (! is_array($translations)) {
            return '';
        }

        $locale ??= static::current();
        $value = $translations[$locale] ?? null;

        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (! $useFallback) {
            return '';
        }

        foreach (array_unique([static::default(), ...static::codes()]) as $fallback) {
            $candidate = $translations[$fallback] ?? null;

            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    /**
     * Bersihkan array terjemahan: hanya locale yang didukung, string ter-trim, buang yang kosong.
     *
     * @return array<string, string>
     */
    public static function clean(array $translations, ?callable $transform = null): array
    {
        $clean = [];

        foreach (static::codes() as $code) {
            $value = $translations[$code] ?? null;

            if (! is_string($value) && ! is_numeric($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($transform) {
                $value = trim((string) $transform($value));
            }

            if ($value !== '') {
                $clean[$code] = $value;
            }
        }

        return $clean;
    }

    /** Tentukan bahasa yang paling cocok untuk pengunjung (cookie → browser → default). */
    public static function preferred(Request $request): string
    {
        $cookie = $request->cookie('locale');

        if (static::isSupported($cookie)) {
            return $cookie;
        }

        foreach ($request->getLanguages() as $language) {
            $code = strtolower(substr($language, 0, 2));

            if (static::isSupported($code)) {
                return $code;
            }
        }

        return static::default();
    }
}
