<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * URL yang aman untuk tombol/menu:
 *  #anchor, /path/relatif, http(s)://..., mailto:..., tel:...
 * Menolak javascript:, data:, dll.
 */
class SafeUrl implements ValidationRule
{
    public static function isValid(string $url): bool
    {
        $url = trim($url);

        if ($url === '' || preg_match('/[\s<>"\'`]/', $url)) {
            return false;
        }

        if (preg_match('/^#[A-Za-z0-9_-]*$/', $url)) {
            return true;
        }

        // Path relatif. "//host" dan "/\host" ditolak: browser memperlakukannya sebagai URL ke domain lain.
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\')) {
            return true;
        }

        if (preg_match('/^(mailto|tel):.+$/i', $url)) {
            return true;
        }

        return preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || ! static::isValid($value)) {
            $fail(__('validation.custom.safe_url'));
        }
    }
}
