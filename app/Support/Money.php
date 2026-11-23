<?php

namespace App\Support;

/** Format Rupiah & terbilang (untuk invoice, kwitansi, email). */
class Money
{
    public static function format(int|float|null $amount, string $locale = 'id'): string
    {
        $amount = (int) round((float) $amount);
        $negative = $amount < 0 ? '-' : '';

        return $locale === 'en'
            ? $negative.'IDR '.number_format(abs($amount), 0, '.', ',')
            : $negative.'Rp '.number_format(abs($amount), 0, ',', '.');
    }

    /** "satu juta lima ratus ribu rupiah" / "one million five hundred thousand rupiah". */
    public static function words(int $amount, string $locale = 'id'): string
    {
        $amount = abs($amount);
        $text = $locale === 'en' ? static::english($amount) : static::indonesian($amount);

        return ucfirst(trim($text)).' rupiah';
    }

    protected static function indonesian(int $n): string
    {
        $units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        return match (true) {
            $n === 0 => 'nol',
            $n < 12 => $units[$n],
            $n < 20 => static::indonesian($n - 10).' belas',
            $n < 100 => static::indonesian(intdiv($n, 10)).' puluh'.static::tail($n % 10, 'indonesian'),
            $n < 200 => 'seratus'.static::tail($n - 100, 'indonesian'),
            $n < 1000 => static::indonesian(intdiv($n, 100)).' ratus'.static::tail($n % 100, 'indonesian'),
            $n < 2000 => 'seribu'.static::tail($n - 1000, 'indonesian'),
            $n < 1_000_000 => static::indonesian(intdiv($n, 1000)).' ribu'.static::tail($n % 1000, 'indonesian'),
            $n < 1_000_000_000 => static::indonesian(intdiv($n, 1_000_000)).' juta'.static::tail($n % 1_000_000, 'indonesian'),
            $n < 1_000_000_000_000 => static::indonesian(intdiv($n, 1_000_000_000)).' miliar'.static::tail($n % 1_000_000_000, 'indonesian'),
            default => static::indonesian(intdiv($n, 1_000_000_000_000)).' triliun'.static::tail($n % 1_000_000_000_000, 'indonesian'),
        };
    }

    protected static function english(int $n): string
    {
        $small = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
            'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

        if ($n < 20) {
            return $small[$n];
        }
        if ($n < 100) {
            return $tens[intdiv($n, 10)].($n % 10 ? '-'.$small[$n % 10] : '');
        }
        if ($n < 1000) {
            return $small[intdiv($n, 100)].' hundred'.static::tail($n % 100, 'english');
        }

        foreach ([1_000_000_000_000 => 'trillion', 1_000_000_000 => 'billion', 1_000_000 => 'million', 1000 => 'thousand'] as $size => $word) {
            if ($n >= $size) {
                return static::english(intdiv($n, $size)).' '.$word.static::tail($n % $size, 'english');
            }
        }

        return '';
    }

    protected static function tail(int $rest, string $language): string
    {
        return $rest > 0 ? ' '.static::$language($rest) : '';
    }
}
