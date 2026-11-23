<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Hapus file upload yang tidak lagi dipakai di database (mis. gambar yang diganti/dihapus).
 * File yang baru diunggah (< 24 jam) tidak disentuh agar form yang belum disimpan aman.
 */
#[Signature('kodesign:prune-uploads {--dry-run : Hanya tampilkan file yang akan dihapus}')]
#[Description('Hapus file upload yang tidak dipakai lagi')]
class PruneUploads extends Command
{
    /** Tabel & kolom yang bisa berisi path upload. */
    private const SOURCES = [
        'pages' => ['og_image'],
        'sections' => ['content', 'settings'],
        'projects' => ['cover', 'gallery'],
        'testimonials' => ['avatar'],
        'founders' => ['photo'],
        'settings' => ['value'],
    ];

    public function handle(): int
    {
        $referenced = $this->referencedPaths();
        $disk = Storage::disk(config('kodesign.uploads.disk'));
        $cutoff = now()->subDay()->getTimestamp();
        $deleted = 0;

        foreach ($disk->allFiles() as $file) {
            if (! preg_match('#^\d{4}/\d{2}/#', $file) || $disk->lastModified($file) > $cutoff) {
                continue;
            }

            // Varian responsif (-640.webp) ikut file aslinya.
            $original = preg_replace('/-\d+\.webp$/', '', $file);
            $isVariant = $original !== $file;

            if ($isVariant ? $this->hasOriginalReferenced($original, $referenced) : isset($referenced[$file])) {
                continue;
            }

            $this->line(($this->option('dry-run') ? '[dry-run] ' : '').'hapus '.$file);

            if (! $this->option('dry-run')) {
                $disk->delete($file);
            }

            $deleted++;
        }

        $this->info("Selesai. {$deleted} file ".($this->option('dry-run') ? 'akan dihapus.' : 'dihapus.'));

        return self::SUCCESS;
    }

    /** @return array<string, true> */
    private function referencedPaths(): array
    {
        $paths = [];

        foreach (self::SOURCES as $table => $columns) {
            DB::table($table)->select($columns)->orderBy($columns[0])->chunk(500, function ($rows) use (&$paths, $columns) {
                foreach ($rows as $row) {
                    foreach ($columns as $column) {
                        // JSON di-escape ("2026\/11\/x.png"), jadi samakan dulu.
                        $value = str_replace('\\/', '/', (string) $row->{$column});
                        preg_match_all('#\d{4}/\d{2}/[A-Za-z0-9_-]{8,64}\.(?:jpe?g|png|webp|gif)#', $value, $matches);

                        foreach ($matches[0] as $path) {
                            $paths[$path] = true;
                        }
                    }
                }
            });
        }

        return $paths;
    }

    private function hasOriginalReferenced(string $withoutExtension, array $referenced): bool
    {
        foreach (['jpg', 'jpeg', 'png', 'webp', 'gif'] as $ext) {
            if (isset($referenced["{$withoutExtension}.{$ext}"])) {
                return true;
            }
        }

        return false;
    }
}
