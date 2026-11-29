<?php

namespace App\Console\Commands;

use App\Http\Controllers\App\BackupController;
use App\Models\Backup;
use App\Services\Backup\BackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Backup database + file ke Google Drive.
 * --requested: hanya jalan bila ada permintaan "Backup sekarang" dari panel (dicek tiap menit oleh jadwal).
 */
#[Signature('codevas:backup {--requested : Jalankan permintaan "Backup sekarang" bila ada}')]
#[Description('Backup database & file ke Google Drive (ZIP terenkripsi)')]
class BackupRun extends Command
{
    public function handle(BackupService $backups): int
    {
        $requested = Backup::query()->where('status', 'requested')->oldest('id')->first();

        if ($this->option('requested')) {
            // Tombol "Cek sekarang" di panel.
            if (Cache::pull(BackupController::VERIFY_FLAG)) {
                rescue(fn () => $backups->verify());
            }

            if (! $requested) {
                return self::SUCCESS;
            }
        }

        $backup = $backups->run($requested ? 'manual' : 'schedule', $requested);

        if ($backup->status !== 'success') {
            $this->error("Backup gagal: {$backup->error}");

            return self::FAILURE;
        }

        $this->info("Backup berhasil: {$backup->filename} (".number_format($backup->size / 1048576, 1).' MB).');

        return self::SUCCESS;
    }
}
