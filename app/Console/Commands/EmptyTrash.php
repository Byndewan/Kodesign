<?php

namespace App\Console\Commands;

use App\Support\Trash;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Hapus permanen klien/project/lead yang sudah lebih dari 30 hari di tempat sampah. */
#[Signature('codevas:empty-trash')]
#[Description('Hapus permanen isi tempat sampah yang lebih dari 30 hari')]
class EmptyTrash extends Command
{
    public function handle(): int
    {
        $count = Trash::purgeExpired();
        $this->info("{$count} data dihapus permanen dari tempat sampah.");

        return self::SUCCESS;
    }
}
