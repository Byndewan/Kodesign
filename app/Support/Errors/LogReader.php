<?php

namespace App\Support\Errors;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Membaca entri terbaru dari file log Laravel (storage/logs/*.log) untuk Mode Developer.
 * Hanya bagian akhir file yang dibaca agar tetap cepat walau log besar.
 */
final class LogReader
{
    private const TAIL_BYTES = 2 * 1024 * 1024;

    private const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    /** Level minimum → semua level yang setara atau lebih parah. */
    public static function levelsFrom(?string $minimum): array
    {
        $index = array_search($minimum, self::LEVELS, true);

        return $index === false ? self::LEVELS : array_slice(self::LEVELS, 0, $index + 1);
    }

    /** File log terbaru (single atau daily). */
    public function file(): ?string
    {
        $files = glob(storage_path('logs/*.log')) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        return $files[0] ?? null;
    }

    /**
     * @return array{file: ?string, size: int, entries: list<array{time: string, level: string, message: string, details: string, error_code: ?string}>}
     */
    public function read(?string $minLevel = null, ?string $search = null, int $limit = 200, ?DevPeriod $period = null): array
    {
        $file = $this->file();
        if (! $file || ! is_readable($file)) {
            return ['file' => null, 'size' => 0, 'entries' => []];
        }

        $size = (int) filesize($file);
        $handle = fopen($file, 'rb');
        if ($size > self::TAIL_BYTES) {
            fseek($handle, -self::TAIL_BYTES, SEEK_END);
        }
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        $levels = self::levelsFrom($minLevel);
        $search = $search !== null ? trim($search) : null;
        $entries = [];

        // Setiap entri diawali "[2026-11-25 10:00:00] local.ERROR: pesan".
        $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}[ T][^\]]*\] [\w-]+\.[A-Z]+:)/m', $content) ?: [];

        foreach (array_reverse($parts) as $part) {
            if (! preg_match('/^\[([^\]]+)\] [\w-]+\.([A-Z]+): (.*)$/s', $part, $m)) {
                continue;
            }

            if ($period && ! $period->isAll()) {
                $time = rescue(fn () => CarbonImmutable::parse($m[1], config('app.timezone')), null, false);
                if ($time && $period->from && $time->lessThan($period->from)) {
                    break; // Dibaca dari yang terbaru: sisanya pasti lebih lama.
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

            $entries[] = [
                'time' => $m[1],
                'level' => $level,
                'message' => Str::limit($message, 600, '…'),
                'details' => Str::limit($details, 12000, "\n…"),
                'error_code' => $code[0] ?? null,
            ];

            if (count($entries) >= $limit) {
                break;
            }
        }

        return ['file' => basename($file), 'size' => $size, 'entries' => $entries];
    }
}
