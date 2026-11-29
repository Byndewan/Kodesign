<?php

namespace App\Support\Errors;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Membaca entri terbaru dari file log Laravel (storage/logs/*.log) untuk Mode Developer.
 *
 * Log dipecah per hari (laravel-2026-11-29.log, disimpan 30 hari). File dibaca dari yang
 * terbaru sesuai filter periode, dan hanya bagian akhir tiap file yang dibaca agar tetap cepat.
 */
final class LogReader
{
    private const TAIL_BYTES = 2 * 1024 * 1024;

    /** Batas total yang dibaca dalam satu permintaan (beberapa file harian). */
    private const MAX_TOTAL_BYTES = 8 * 1024 * 1024;

    private const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    /** Level minimum → semua level yang setara atau lebih parah. */
    public static function levelsFrom(?string $minimum): array
    {
        $index = array_search($minimum, self::LEVELS, true);

        return $index === false ? self::LEVELS : array_slice(self::LEVELS, 0, $index + 1);
    }

    /** @return list<string> file log, terbaru dulu */
    public function files(): array
    {
        $files = glob(storage_path('logs/*.log')) ?: [];
        usort($files, fn ($a, $b) => [$this->fileDate($b)?->timestamp ?? filemtime($b), filemtime($b)] <=> [$this->fileDate($a)?->timestamp ?? filemtime($a), filemtime($a)]);

        return $files;
    }

    /** File log terbaru. */
    public function file(): ?string
    {
        return $this->files()[0] ?? null;
    }

    /** Tanggal dari nama file harian (laravel-2026-11-29.log); null untuk file tunggal lama. */
    private function fileDate(string $path): ?CarbonImmutable
    {
        return preg_match('/-(\d{4}-\d{2}-\d{2})\.log$/', $path, $m)
            ? CarbonImmutable::createFromFormat('Y-m-d', $m[1], config('app.timezone'))->startOfDay()
            : null;
    }

    /**
     * @return array{file: ?string, files: int, size: int, entries: list<array{time: string, level: string, message: string, details: string, error_code: ?string}>}
     */
    public function read(?string $minLevel = null, ?string $search = null, int $limit = 200, ?DevPeriod $period = null): array
    {
        $files = array_values(array_filter($this->files(), function (string $file) use ($period) {
            if (! is_readable($file)) {
                return false;
            }
            $date = $this->fileDate($file);
            if (! $date || ! $period || $period->isAll()) {
                return true;
            }

            // File harian di luar periode tidak perlu dibuka.
            return (! $period->from || $date->endOfDay()->greaterThanOrEqualTo($period->from))
                && (! $period->to || $date->lessThanOrEqualTo($period->to));
        }));

        if (! $files) {
            return ['file' => null, 'files' => 0, 'size' => 0, 'entries' => []];
        }

        $levels = self::levelsFrom($minLevel);
        $search = $search !== null ? trim($search) : null;
        $entries = [];
        $readBytes = 0;

        foreach ($files as $file) {
            if (count($entries) >= $limit || $readBytes >= self::MAX_TOTAL_BYTES) {
                break;
            }

            $content = $this->tail($file);
            $readBytes += strlen($content);

            foreach ($this->parse($content, $levels, $search, $period) as $entry) {
                $entries[] = $entry;
                if (count($entries) >= $limit) {
                    break;
                }
            }
        }

        return [
            'file' => basename($files[0]),
            'files' => count($files),
            'size' => array_sum(array_map(fn ($f) => (int) filesize($f), $files)),
            'entries' => $entries,
        ];
    }

    private function tail(string $file): string
    {
        $size = (int) filesize($file);
        $handle = fopen($file, 'rb');
        if ($size > self::TAIL_BYTES) {
            fseek($handle, -self::TAIL_BYTES, SEEK_END);
        }
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    /** @return \Generator<array{time: string, level: string, message: string, details: string, error_code: ?string}> */
    private function parse(string $content, array $levels, ?string $search, ?DevPeriod $period): \Generator
    {
        // Setiap entri diawali "[2026-11-25 10:00:00] local.ERROR: pesan".
        $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}[ T][^\]]*\] [\w-]+\.[A-Z]+:)/m', $content) ?: [];

        foreach (array_reverse($parts) as $part) {
            if (! preg_match('/^\[([^\]]+)\] [\w-]+\.([A-Z]+): (.*)$/s', $part, $m)) {
                continue;
            }

            if ($period && ! $period->isAll()) {
                $time = rescue(fn () => CarbonImmutable::parse($m[1], config('app.timezone')), null, false);
                if ($time && $period->from && $time->lessThan($period->from)) {
                    return; // Dibaca dari yang terbaru: sisanya di file ini pasti lebih lama.
                }
                if ($time && ! $period->contains($time)) {
                    continue;
                }
            }

            $level = strtolower($m[2]);
            if (! in_array($level, $levels, true)) {
                continue;
            }
            if ($search && ! Str::contains($part, $search, ignoreCase: true)) {
                continue;
            }

            [$message, $details] = array_pad(explode("\n", trim($m[3]), 2), 2, '');
            // Konteks JSON ({"error_code":…,"exception":…}) dipindah ke detail agar judul mudah dibaca.
            if (preg_match('/^(.*?) (\{".*)$/s', $message, $split)) {
                [$message, $details] = [$split[1], trim($split[2]."\n".$details)];
            }
            preg_match('/ERR-\d{4}-[A-Z0-9]{5}/', $part, $code);

            yield [
                'time' => $m[1],
                'level' => $level,
                'message' => Str::limit($message, 600, '…'),
                'details' => Str::limit($details, 12000, "\n…"),
                'error_code' => $code[0] ?? null,
            ];
        }
    }
}
