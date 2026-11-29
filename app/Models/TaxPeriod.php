<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** PPh Final per masa (bulan): omzet, pajak terutang, yang dipotong klien, dan setoran. */
class TaxPeriod extends Model
{
    use Concerns\Audited;

    protected $fillable = [
        'tax', 'year', 'month', 'turnover', 'taxable_turnover', 'tax_amount', 'withheld_amount',
        'accrued_at', 'paid_at', 'paid_amount', 'paid_from_account_id', 'reference',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'turnover' => 'integer',
            'taxable_turnover' => 'integer',
            'tax_amount' => 'integer',
            'withheld_amount' => 'integer',
            'paid_amount' => 'integer',
            'accrued_at' => 'datetime',
            'paid_at' => 'date',
        ];
    }

    public function paidFrom(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    public function start(): Carbon
    {
        return Carbon::create($this->year, $this->month, 1)->startOfDay();
    }

    public function end(): Carbon
    {
        return $this->start()->endOfMonth()->startOfDay();
    }

    /** Batas setor PPh Final: tanggal 15 bulan berikutnya. */
    public function dueDate(): Carbon
    {
        return $this->start()->addMonth()->day(15);
    }

    /** Yang harus disetor sendiri (terutang − dipotong klien). */
    public function payable(): int
    {
        return max(0, $this->tax_amount - $this->withheld_amount);
    }

    public function label(): string
    {
        return $this->start()->locale('id')->translatedFormat('F Y');
    }
}
