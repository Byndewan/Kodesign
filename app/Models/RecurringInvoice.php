<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Template invoice berulang (mis. maintenance website bulanan). */
class RecurringInvoice extends Model
{
    use Concerns\Audited;

    public const INTERVALS = [1 => 'Bulanan', 3 => 'Per 3 bulan', 6 => 'Per 6 bulan', 12 => 'Tahunan'];

    protected $fillable = [
        'client_id', 'client_project_id', 'title', 'items', 'discount', 'ppn', 'every_months', 'next_issue_date',
        'end_date', 'due_days', 'auto_send', 'is_active', 'notes', 'last_issued_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'discount' => 'integer',
            'ppn' => 'boolean',
            'every_months' => 'integer',
            'next_issue_date' => 'date',
            'end_date' => 'date',
            'due_days' => 'integer',
            'auto_send' => 'boolean',
            'is_active' => 'boolean',
            'last_issued_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('id');
    }

    public function intervalLabel(): string
    {
        return self::INTERVALS[$this->every_months] ?? "Per {$this->every_months} bulan";
    }

    /** Label periode tagihan, mis. "Desember 2026" atau "Des 2026 – Feb 2027". */
    public function periodLabel(Carbon $start, string $locale = 'id'): string
    {
        $start = $start->copy()->locale($locale);
        if ($this->every_months === 1) {
            return $start->translatedFormat('F Y');
        }
        if ($this->every_months === 12) {
            return $start->translatedFormat('M Y').' – '.$start->copy()->addMonthsNoOverflow(11)->translatedFormat('M Y');
        }

        return $start->translatedFormat('M Y').' – '.$start->copy()->addMonthsNoOverflow($this->every_months - 1)->translatedFormat('M Y');
    }

    /** Masih ada jadwal berikutnya? */
    public function isDue(Carbon $today): bool
    {
        return $this->is_active
            && $this->next_issue_date->lte($today)
            && ($this->end_date === null || $this->next_issue_date->lte($this->end_date));
    }

    /** Subtotal per periode (sebelum diskon & PPN). */
    public function subtotal(): int
    {
        return (int) collect($this->items)->sum(fn ($i) => (int) round((float) $i['qty'] * (int) $i['price']));
    }
}
