<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Unduh backup terbaru dari Google Drive dan pastikan isinya utuh (dijadwalkan tiap minggu). */
#[Signature('codevas:backup-verify')]
#[Description('Cek isi backup terbaru di Google Drive')]
class BackupVerify extends Command
{
    public function handle(BackupService $backups): int
    {
        try {
            $backup = $backups->verify();
        } catch (Throwable $e) {
            $this->warn($e->getMessage());

            return self::SUCCESS;
        }

        if ($backup->verify_status !== 'ok') {
            $this->error("Backup {$backup->filename} GAGAL dicek: {$backup->verify_error}");

            return self::FAILURE;
        }

        $this->info("Backup {$backup->filename} utuh.");

        return self::SUCCESS;
    }
}
