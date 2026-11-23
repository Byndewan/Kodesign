<?php

namespace App\Models\Concerns;

use App\Support\ContentCache;

/** Model konten publik: setiap perubahan membuat cache HTML situs basi. */
trait BumpsContentVersion
{
    public static function bootBumpsContentVersion(): void
    {
        $bump = fn () => ContentCache::instance()->bump();

        static::saved($bump);
        static::deleted($bump);
    }
}
