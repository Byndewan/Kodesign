<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rebrand kodesign → codevas pada konten yang tersimpan di database
 * (pengaturan situs, isi section, halaman, portfolio, testimoni, founder).
 *
 * Path/URL file (logo, gambar, dokumen) tidak diubah agar tidak memutus file yang sudah diupload.
 * Data transaksi & riwayat (pesan, chat, lead, invoice, jurnal, kode project lama) juga tidak diubah.
 */
return new class extends Migration
{
    /** Kolom JSON berisi teks yang tampil di situs. */
    private const COLUMNS = [
        'settings' => ['value'],
        'pages' => ['title', 'meta_title', 'meta_description'],
        'sections' => ['content', 'settings'],
        'projects' => ['title', 'summary', 'description'],
        'testimonials' => ['role', 'quote'],
        'founders' => ['role', 'bio', 'quote', 'socials'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)->select(['id', ...$columns])->chunkById(200, function ($rows) use ($table, $columns) {
                foreach ($rows as $row) {
                    $changes = [];

                    foreach ($columns as $column) {
                        $raw = $row->{$column};

                        if (! is_string($raw) || stripos($raw, 'kodesign') === false) {
                            continue;
                        }

                        $decoded = json_decode($raw, true);
                        $updated = json_last_error() === JSON_ERROR_NONE
                            ? json_encode($this->rename($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                            : $this->renameString($raw);

                        if ($updated !== $raw) {
                            $changes[$column] = $updated;
                        }
                    }

                    if ($changes) {
                        DB::table($table)->where('id', $row->id)->update($changes);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan otomatis: konten bisa sudah diedit sesudah rebrand.
    }

    private function rename(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->rename($item), $value);
        }

        return is_string($value) ? $this->renameString($value) : $value;
    }

    private function renameString(string $value): string
    {
        // Path / URL file upload dibiarkan apa adanya.
        if (preg_match('/\.(png|jpe?g|webp|gif|svg|avif|ico|pdf|mp4|webm|zip)(\?.*)?$/i', $value)) {
            return $value;
        }

        return preg_replace_callback('/kodesign/i', fn (array $m) => match (true) {
            $m[0] === strtoupper($m[0]) => 'CODEVAS',
            ctype_upper($m[0][0]) => 'Codevas',
            default => 'codevas',
        }, $value);
    }
};
