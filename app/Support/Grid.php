<?php

namespace App\Support;

/**
 * Class grid Tailwind yang ditulis literal agar terdeteksi saat build
 * (Tailwind tidak bisa membaca class yang dirangkai dinamis).
 */
class Grid
{
    private const MAP = [
        'sm' => [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-4'],
        'md' => [1 => 'md:grid-cols-1', 2 => 'md:grid-cols-2', 3 => 'md:grid-cols-3', 4 => 'md:grid-cols-4'],
        'lg' => [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4'],
    ];

    /** Contoh: Grid::cols(5, max: 4, breakpoint: 'md') → 'md:grid-cols-4' */
    public static function cols(int $count, int $max = 4, string $breakpoint = 'md'): string
    {
        $columns = max(1, min($max, $count, 4));

        return self::MAP[$breakpoint][$columns] ?? '';
    }
}
