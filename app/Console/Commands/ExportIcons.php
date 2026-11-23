<?php

namespace App\Console\Commands;

use App\Support\Icons;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Salin set ikon (app/Support/Icons.php) ke JSON untuk komponen Vue — satu sumber ikon. */
#[Signature('kodesign:icons')]
#[Description('Ekspor set ikon ke resources/js/inertia/icons.json')]
class ExportIcons extends Command
{
    public function handle(): int
    {
        $path = resource_path('js/inertia/icons.json');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, json_encode(Icons::PATHS, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");

        $this->info(count(Icons::PATHS).' ikon diekspor ke '.$path);

        return self::SUCCESS;
    }
}
