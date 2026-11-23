<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;

/**
 * Memastikan nilai adalah path file hasil upload CMS (bukan path sembarang),
 * contoh: 2026/11/01jabc...xyz.png — dan file-nya benar-benar ada.
 */
class UploadPath implements ValidationRule
{
    public const PATTERN = '#^\d{4}/\d{2}/[A-Za-z0-9_-]{8,64}\.(jpg|jpeg|png|webp|gif)$#';

    public static function isValid(string $path): bool
    {
        return preg_match(self::PATTERN, $path) === 1
            && Storage::disk(config('kodesign.uploads.disk'))->exists($path);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || ! static::isValid($value)) {
            $fail(__('validation.custom.upload_path'));
        }
    }
}
