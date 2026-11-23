<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Slug
{
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Bentuk slug dari input; jika kosong, dari teks cadangan (mis. judul). */
    public static function from(?string $value, ?string $fallback = null): string
    {
        $slug = Str::slug((string) $value);

        if ($slug === '' && $fallback !== null) {
            $slug = Str::slug($fallback);
        }

        return Str::limit($slug, 110, '');
    }

    /**
     * Slug unik untuk model: tambahkan -2, -3, … bila sudah dipakai.
     *
     * @param  class-string<Model>  $model
     */
    public static function unique(string $model, string $slug, ?int $ignoreId = null, array $reserved = []): string
    {
        $base = $slug !== '' ? $slug : 'item';
        $candidate = $base;
        $i = 2;

        while (in_array($candidate, $reserved, true) || $model::query()
            ->where('slug', $candidate)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists()) {
            $candidate = "{$base}-{$i}";
            $i++;
        }

        return $candidate;
    }
}
