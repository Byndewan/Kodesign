<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\Backup\BackupService;
use App\Services\Backup\DatabaseDumper;
use App\Support\Audit\Audit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulihkan backup (SENGAJA hanya lewat server, tidak ada tombolnya di web).
 *
 * Sumber: path file ZIP lokal, ID backup di panel, atau "latest" (diunduh dari Google Drive).
 * Sebelum menimpa, database saat ini disalin dulu ke storage/app/backup-safety/ sebagai pengaman.
 */
#[Signature('codevas:backup-restore {source : path file .zip, ID backup, atau "latest"} {--only=all : all | database | files} {--force : lewati konfirmasi (hati-hati)}')]
#[Description('Pulihkan database & file dari backup')]
class BackupRestore extends Command
{
    public function handle(BackupService $backups, DatabaseDumper $dumper): int
    {
        $only = (string) $this->option('only');
        if (! in_array($only, ['all', 'database', 'files'], true)) {
            $this->error('--only harus all, database, atau files.');

            return self::INVALID;
        }

        $source = (string) $this->argument('source');
        $temp = null;

        if (! is_file($source)) {
            $backup = $source === 'latest'
                ? Backup::query()->available()->latest('finished_at')->first()
                : Backup::query()->available()->find((int) $source);

            if (! $backup) {
                $this->error('Backup tidak ditemukan (file lokal tidak ada, dan tidak ada backup tersebut di Google Drive).');

                return self::FAILURE;
            }

            $temp = storage_path('app/backup-tmp/restore-'.$backup->id.'.zip');
            File::ensureDirectoryExists(dirname($temp));
            $this->info("Mengunduh {$backup->filename} dari Google Drive…");
            $backups->downloadToLocal($backup, $temp);
            $source = $temp;
        }

        $this->warn('PERHATIAN: data '.($only === 'all' ? 'database & file' : $only).' di server ini akan DITIMPA dengan isi backup.');
        if (! $this->option('force') && $this->ask('Ketik PULIHKAN untuk melanjutkan') !== 'PULIHKAN') {
            $this->line('Dibatalkan.');
            $temp && @unlink($temp);

            return self::FAILURE;
        }

        // Pengaman: salinan database saat ini sebelum ditimpa.
        if ($only !== 'files') {
            $safety = storage_path('app/backup-safety/before-restore-'.now()->format('Y-m-d-His').'-'.$dumper->filename());
            File::ensureDirectoryExists(dirname($safety));
            $dumper->dump($safety);
            $this->line("Salinan database sebelum dipulihkan: {$safety}");
        }

        Artisan::call('down', ['--retry' => 60]);

        try {
            $manifest = $backups->restore($source, $only);
        } catch (Throwable $e) {
            $this->error('Pemulihan gagal: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            Artisan::call('up');
            $temp && @unlink($temp);
        }

        Log::warning("[Backup] Data dipulihkan dari backup {$manifest['created_at']} ({$only}).");
        Audit::record('backup.restored', 'backup', null, "Backup {$manifest['created_at']}", null, ['only' => $only, 'source' => basename((string) $this->argument('source'))]);
        $this->info("Selesai. Data dipulihkan dari backup {$manifest['created_at']}.");
        $this->line('Jalankan `php artisan migrate --force` bila backup berasal dari versi aplikasi yang lebih lama.');

        return self::SUCCESS;
    }
}
