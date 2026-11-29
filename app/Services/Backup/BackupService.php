<?php

namespace App\Services\Backup;

use App\Events\AdminDataChanged;
use App\Mail\TeamNotification;
use App\Models\Backup;
use App\Models\User;
use App\Realtime\Realtime;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Backup harian: database + file (bukti transfer, lampiran, file project, gambar CMS) → 1 ZIP
 * terenkripsi AES-256 → Google Drive akun khusus backup. Simpanan 7 harian / 4 mingguan / 6 bulanan,
 * isi dicek tiap minggu, dan developer diberi tahu bila gagal.
 */
class BackupService
{
    /** Folder yang ikut di-backup: nama di dalam ZIP => path di server. */
    public static function directories(): array
    {
        return config('codevas.backup.directories') ?: [
            'storage-private' => storage_path('app/private'),
            'storage-public' => storage_path('app/public'),
            'public-uploads' => public_path('uploads'),
        ];
    }

    public function __construct(protected BackupDrive $drive, protected DatabaseDumper $dumper) {}

    /** Hal yang belum siap (kosong = siap backup). @return list<string> */
    public function problems(): array
    {
        return array_values(array_filter([
            blank(config('codevas.backup.password')) ? 'BACKUP_PASSWORD belum diisi di .env.' : null,
            ! class_exists(ZipArchive::class) ? 'Ekstensi PHP zip belum aktif.' : null,
            class_exists(ZipArchive::class) && ! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256) ? 'Ekstensi zip tidak mendukung enkripsi AES-256 (perbarui libzip).' : null,
            ! $this->drive->connected() ? 'Akun Google untuk backup belum terhubung.' : null,
        ]));
    }

    /** Catat permintaan "Backup sekarang"; dijalankan oleh jadwal (cron) dalam ±1 menit. */
    public function request(?User $user): Backup
    {
        Audit::record('backup.requested', 'backup');

        return Backup::query()->where('status', 'requested')->first()
            ?? Backup::query()->create(['status' => 'requested', 'trigger' => 'manual', 'requested_by' => $user?->id]);
    }

    // ================================================================ backup

    public function run(string $trigger = 'schedule', ?Backup $backup = null): Backup
    {
        $lock = Cache::lock('codevas-backup', 3 * 3600);
        if (! $lock->get()) {
            throw new RuntimeException('Backup lain sedang berjalan.');
        }

        $backup ??= Backup::query()->create(['status' => 'running', 'trigger' => $trigger]);
        $backup->forceFill(['status' => 'running', 'started_at' => now(), 'error' => null])->save();
        $work = storage_path('app/backup-tmp/'.Str::random(12));

        try {
            if ($problems = $this->problems()) {
                throw new RuntimeException(implode(' ', $problems));
            }

            File::ensureDirectoryExists($work);
            $name = 'codevas-backup-'.now()->format('Y-m-d-His').'.zip';
            $zipPath = $work.'/'.$name;

            $manifest = $this->build($work, $zipPath);
            $fileId = $this->drive->upload($zipPath, $name);

            $backup->forceFill([
                'status' => 'success',
                'filename' => $name,
                'size' => filesize($zipPath),
                'checksum' => hash_file('sha256', $zipPath),
                'manifest' => $manifest,
                'drive_file_id' => $fileId,
                'finished_at' => now(),
            ])->save();

            rescue(fn () => $this->prune(), report: true);
        } catch (Throwable $e) {
            $backup->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 2000, '…'), 'finished_at' => now()])->save();
            Log::error("Backup gagal: {$e->getMessage()}");
            $this->alert('Backup gagal', 'Backup otomatis ke Google Drive GAGAL. Data terbaru belum aman tersimpan di luar server.', $e->getMessage());
        } finally {
            File::deleteDirectory($work);
            $lock->release();
            rescue(fn () => Realtime::defer(new AdminDataChanged('backups', 'Backup '.($backup->status === 'success' ? 'selesai' : 'gagal'))), report: false);
        }

        return $backup->fresh();
    }

    /** Susun ZIP terenkripsi: manifest.json, database, dan file. @return array manifest */
    private function build(string $work, string $zipPath): array
    {
        $dumpPath = $work.'/'.$this->dumper->filename();
        $db = $this->dumper->dump($dumpPath);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File ZIP backup tidak bisa dibuat.');
        }

        $password = (string) config('codevas.backup.password');
        $zip->setPassword($password);
        $add = function (string $source, string $entry) use ($zip) {
            $zip->addFile($source, $entry);
            $zip->setEncryptionName($entry, ZipArchive::EM_AES_256);
        };

        $add($dumpPath, $this->dumper->filename());

        $files = 0;
        $bytes = 0;
        foreach (self::directories() as $label => $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getFilename() === '.gitignore') {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
                // File sementara backup sendiri tidak ikut.
                if ($label === 'storage-private' && str_starts_with($relative, 'backup-tmp/')) {
                    continue;
                }
                $add($file->getPathname(), "files/{$label}/{$relative}");
                $files++;
                $bytes += $file->getSize();
            }
        }

        $manifest = [
            'app' => config('app.name'),
            'created_at' => now()->toIso8601String(),
            'database' => [
                'driver' => $db['driver'],
                'method' => $db['method'],
                'file' => $this->dumper->filename(),
                'sha256' => hash_file('sha256', $dumpPath),
                'tables' => $db['tables'],
            ],
            'files' => ['count' => $files, 'bytes' => $bytes, 'directories' => array_keys(self::directories())],
            'restore' => 'php artisan codevas:backup-restore <file.zip> (butuh BACKUP_PASSWORD & APP_KEY yang sama)',
        ];

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256);

        if (! $zip->close()) {
            throw new RuntimeException('File ZIP backup gagal ditulis.');
        }

        return $manifest;
    }

    // ================================================================ simpanan 7 / 4 / 6

    /** Hapus dari Drive backup yang tidak termasuk 7 harian, 4 mingguan, dan 6 bulanan terbaru. */
    public function prune(): int
    {
        $backups = Backup::query()->available()->orderByDesc('finished_at')->get();
        $keep = $this->keepIds($backups->map(fn (Backup $b) => ['id' => $b->id, 'at' => CarbonImmutable::parse($b->finished_at)])->all());

        $pruned = 0;
        foreach ($backups as $backup) {
            if (in_array($backup->id, $keep, true)) {
                continue;
            }
            $this->drive->delete($backup->drive_file_id);
            $backup->forceFill(['pruned_at' => now()])->save();
            $pruned++;
        }

        return $pruned;
    }

    /**
     * Aturan simpanan: backup terbaru di tiap hari (7 hari), tiap minggu (4 minggu), dan tiap bulan (6 bulan).
     *
     * @param  list<array{id: int, at: CarbonImmutable}>  $items  urut terbaru dulu
     * @return list<int>
     */
    public function keepIds(array $items): array
    {
        $limits = config('codevas.backup.keep', ['daily' => 7, 'weekly' => 4, 'monthly' => 6]);
        $tz = config('app.timezone');
        $buckets = [
            'daily' => fn (CarbonImmutable $at) => $at->timezone($tz)->format('Y-m-d'),
            'weekly' => fn (CarbonImmutable $at) => $at->timezone($tz)->format('o-W'),
            'monthly' => fn (CarbonImmutable $at) => $at->timezone($tz)->format('Y-m'),
        ];

        $keep = [];
        foreach ($buckets as $type => $key) {
            $seen = [];
            foreach ($items as $item) {
                $bucket = $key($item['at']);
                if (isset($seen[$bucket])) {
                    continue;
                }
                if (count($seen) >= (int) ($limits[$type] ?? 0)) {
                    break;
                }
                $seen[$bucket] = true;
                $keep[$item['id']] = true;
            }
        }

        // Backup terbaru selalu disimpan.
        if ($items) {
            $keep[$items[0]['id']] = true;
        }

        return array_keys($keep);
    }

    // ================================================================ cek isi

    /** Unduh backup terbaru dari Drive, buka dengan password, dan pastikan isinya utuh. */
    public function verify(?Backup $backup = null): Backup
    {
        $backup ??= Backup::query()->available()->latest('finished_at')->first();
        if (! $backup) {
            throw new RuntimeException('Belum ada backup yang berhasil untuk dicek.');
        }

        $work = storage_path('app/backup-tmp/verify-'.Str::random(8));
        File::ensureDirectoryExists($work);

        try {
            $zipPath = $work.'/backup.zip';
            $this->drive->download($backup->drive_file_id, $zipPath);

            if ($backup->checksum && ! hash_equals($backup->checksum, (string) hash_file('sha256', $zipPath))) {
                throw new RuntimeException('Checksum file di Drive berbeda dengan saat dibuat (file rusak/berubah).');
            }

            $this->extractAndCheck($zipPath, $work.'/x');

            $backup->forceFill(['verified_at' => now(), 'verify_status' => 'ok', 'verify_error' => null])->save();
        } catch (Throwable $e) {
            $backup->forceFill(['verified_at' => now(), 'verify_status' => 'failed', 'verify_error' => Str::limit($e->getMessage(), 2000, '…')])->save();
            $this->alert('Cek backup gagal', "Backup {$backup->filename} tidak lolos pengecekan isi. Backup ini mungkin tidak bisa dipulihkan.", $e->getMessage());
        } finally {
            File::deleteDirectory($work);
        }

        return $backup->fresh();
    }

    /**
     * Ekstrak ZIP terenkripsi dan cocokkan dengan manifest (checksum dump, dump tidak terpotong, jumlah file).
     *
     * @return array manifest
     */
    public function extractAndCheck(string $zipPath, string $target): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('File backup bukan ZIP yang valid.');
        }

        $zip->setPassword((string) config('codevas.backup.password'));
        $manifestJson = $zip->getFromName('manifest.json');
        if ($manifestJson === false) {
            $zip->close();
            throw new RuntimeException('manifest.json tidak bisa dibaca — BACKUP_PASSWORD salah atau file rusak.');
        }
        $manifest = json_decode($manifestJson, true);

        File::ensureDirectoryExists($target);
        if (! $zip->extractTo($target)) {
            $zip->close();
            throw new RuntimeException('Isi backup gagal diekstrak.');
        }
        $zip->close();

        $dump = $target.'/'.$manifest['database']['file'];
        if (! hash_equals((string) $manifest['database']['sha256'], (string) hash_file('sha256', $dump))) {
            throw new RuntimeException('Checksum database di dalam backup tidak cocok.');
        }
        if (! DatabaseDumper::looksComplete($dump, $manifest['database']['driver'])) {
            throw new RuntimeException('File database di dalam backup terpotong / tidak lengkap.');
        }

        $count = is_dir($target.'/files') ? iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target.'/files', RecursiveDirectoryIterator::SKIP_DOTS))) : 0;
        if ($count !== (int) $manifest['files']['count']) {
            throw new RuntimeException("Jumlah file tidak cocok: {$count} di backup, {$manifest['files']['count']} di manifest.");
        }

        return $manifest;
    }

    // ================================================================ pulihkan (hanya lewat artisan)

    /**
     * @param  'all'|'database'|'files'  $only
     * @return array manifest
     */
    public function restore(string $zipPath, string $only = 'all'): array
    {
        $work = storage_path('app/backup-tmp/restore-'.Str::random(8));

        try {
            $manifest = $this->extractAndCheck($zipPath, $work);

            if ($manifest['database']['driver'] !== $this->dumper->driver()) {
                throw new RuntimeException("Backup dari database {$manifest['database']['driver']}, server ini memakai {$this->dumper->driver()}.");
            }

            if (in_array($only, ['all', 'database'], true)) {
                $this->dumper->restore($work.'/'.$manifest['database']['file']);
            }

            if (in_array($only, ['all', 'files'], true)) {
                foreach (self::directories() as $label => $dir) {
                    if (is_dir($work."/files/{$label}")) {
                        File::ensureDirectoryExists($dir);
                        File::copyDirectory($work."/files/{$label}", $dir);
                    }
                }
            }

            return $manifest;
        } finally {
            File::deleteDirectory($work);
        }
    }

    public function downloadToLocal(Backup $backup, string $target): void
    {
        $this->drive->download($backup->drive_file_id, $target);
    }

    // ================================================================ peringatan

    private function alert(string $title, string $intro, string $detail): void
    {
        rescue(fn () => Realtime::defer(new AdminDataChanged('backups', $title)), report: false);

        try {
            $emails = User::query()->where('is_developer', true)->where('is_active', true)->pluck('email')->filter()->all();
            foreach ($emails as $email) {
                // Langsung (tanpa queue): bisa jadi queue juga sedang bermasalah.
                Mail::to($email)->sendNow(new TeamNotification($title, $intro, route('app.backups.index'), Str::limit($detail, 500)));
            }
        } catch (Throwable $e) {
            Log::error('Gagal mengirim peringatan backup: '.$e->getMessage());
        }
    }
}
