<?php

namespace App\Console\Commands;

use App\Support\ContentCache;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Buat cache HTML situs publik (header, footer, section) basi, misalnya setelah deploy template baru.
 * Otomatis ikut dijalankan oleh `php artisan optimize` (lihat AppServiceProvider).
 */
#[Signature('codevas:refresh-content')]
#[Description('Segarkan cache HTML situs publik (jalankan setelah deploy)')]
class RefreshContentCache extends Command
{
    public function handle(): int
    {
        ContentCache::instance()->bump();
        $this->info('Cache konten situs disegarkan.');

        return self::SUCCESS;
    }
}
