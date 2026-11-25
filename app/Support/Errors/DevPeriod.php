<?php

namespace App\Support\Errors;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Throwable;

/**
 * Filter periode global Mode Developer (Ringkasan, Error, Job gagal, Log).
 *
 * Diambil dari ?period= (dan ?from= & ?to= untuk rentang sendiri), lalu dari cookie "dev_period"
 * yang disimpan browser, default 7 hari terakhir. Cari kode, cek kesehatan, dan badge di menu
 * TIDAK memakai periode ini.
 */
final class DevPeriod
{
    public const COOKIE = 'dev_period';

    public const DEFAULT = '7d';

    public const OPTIONS = [
        'today' => 'Hari ini',
        'yesterday' => 'Kemarin',
        '7d' => '7 hari',
        '30d' => '30 hari',
        'all' => 'Semua',
        'custom' => 'Pilih tanggal',
    ];

    private function __construct(
        public readonly string $key,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $key = (string) $request->query('period', '');
        $from = $request->query('from');
        $to = $request->query('to');

        // Tanpa parameter → pilihan terakhir yang tersimpan di browser ("7d" atau "custom:2026-11-01:2026-11-20").
        if ($key === '') {
            $saved = (string) $request->cookie(self::COOKIE, '');
            [$key, $from, $to] = array_pad(explode(':', $saved, 3), 3, null);
        }

        return self::make((string) $key, is_string($from) ? $from : null, is_string($to) ? $to : null);
    }

    public static function make(string $key, ?string $from = null, ?string $to = null): self
    {
        $tz = config('app.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();

        if ($key === 'custom') {
            $start = self::date($from, $tz);
            $end = self::date($to, $tz);
            if ($start && $end) {
                [$start, $end] = $start->greaterThan($end) ? [$end, $start] : [$start, $end];

                return new self('custom', $start->startOfDay(), $end->endOfDay());
            }
            $key = self::DEFAULT;
        }

        return match ($key) {
            'today' => new self('today', $today, null),
            'yesterday' => new self('yesterday', $today->subDay(), $today->subSecond()),
            '30d' => new self('30d', $today->subDays(29), null),
            'all' => new self('all', null, null),
            default => new self('7d', $today->subDays(6), null),
        };
    }

    private static function date(?string $value, string $tz): ?CarbonImmutable
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value, $tz);
        } catch (Throwable) {
            return null;
        }
    }

    public function isAll(): bool
    {
        return $this->from === null && $this->to === null;
    }

    /** Batasi query pada kolom waktu tertentu. */
    public function apply($query, string $column)
    {
        return $query
            ->when($this->from, fn ($q) => $q->where($column, '>=', $this->from))
            ->when($this->to, fn ($q) => $q->where($column, '<=', $this->to));
    }

    public function contains(CarbonImmutable $time): bool
    {
        return (! $this->from || $time->greaterThanOrEqualTo($this->from)) && (! $this->to || $time->lessThanOrEqualTo($this->to));
    }

    public function label(): string
    {
        if ($this->key === 'custom') {
            return $this->from->translatedFormat('j M Y').($this->from->isSameDay($this->to) ? '' : ' – '.$this->to->translatedFormat('j M Y'));
        }

        return match ($this->key) {
            '7d' => '7 hari terakhir',
            '30d' => '30 hari terakhir',
            default => self::OPTIONS[$this->key],
        };
    }

    /** Untuk prop Inertia & tautan ("period", "from", "to"). */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'from' => $this->key === 'custom' ? $this->from->toDateString() : null,
            'to' => $this->key === 'custom' ? $this->to->toDateString() : null,
            'label' => $this->label(),
            'options' => self::OPTIONS,
        ];
    }

    /**
     * Hari-hari untuk grafik batang: dari awal periode (atau data tertua, maks. 90 hari) sampai akhir.
     *
     * @return list<CarbonImmutable>
     */
    public function days(?CarbonImmutable $oldest = null): array
    {
        $tz = config('app.timezone');
        $end = ($this->to ?? CarbonImmutable::now($tz))->startOfDay();
        $start = $this->from?->startOfDay()
            ?? ($oldest?->timezone($tz)->startOfDay() ?? $end->subDays(6));
        $start = $start->max($end->subDays(89));

        $days = [];
        for ($d = $start; $d->lessThanOrEqualTo($end); $d = $d->addDay()) {
            $days[] = $d;
        }

        return $days;
    }
}
