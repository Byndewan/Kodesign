<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\Concerns\HasLineItems;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    use Concerns\Audited;
    use HasLineItems;

    protected $fillable = [
        'number', 'client_id', 'client_project_id', 'quote_id', 'recurring_invoice_id', 'period_label', 'title', 'issue_date', 'due_date', 'status',
        'items', 'subtotal', 'discount', 'ppn_rate', 'ppn_amount', 'total', 'amount_paid',
        'notes', 'terms', 'sent_at', 'paid_at', 'voided_at', 'void_reason', 'last_reminded_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'items' => 'array',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'ppn_rate' => 'float',
            'ppn_amount' => 'integer',
            'total' => 'integer',
            'amount_paid' => 'integer',
            'issue_date' => 'date',
            'due_date' => 'date',
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
            'last_reminded_at' => 'datetime',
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

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recurring(): BelongsTo
    {
        return $this->belongsTo(RecurringInvoice::class, 'recurring_invoice_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    // ---------------------------------------------------------------- scope

    public function scopeIssued(Builder $query): void
    {
        $query->where('status', '!=', InvoiceStatus::Draft->value);
    }

    public function scopeOutstanding(Builder $query): void
    {
        $query->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::Partial->value]);
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::Partial->value])
            ->whereDate('due_date', '<', today());
    }

    // ---------------------------------------------------------------- logika

    public function displayNumber(): string
    {
        return $this->number ?? 'DRAFT-'.$this->id;
    }

    public function balance(): int
    {
        return max(0, (int) $this->total - (int) $this->amount_paid);
    }

    /** Total bukti bayar dari klien yang masih menunggu verifikasi tim. */
    public function pendingAmount(): int
    {
        // Tanpa ORDER BY (relasi payments() memakai latest) agar aman di MySQL ONLY_FULL_GROUP_BY.
        return (int) Payment::query()->where('invoice_id', $this->id)
            ->where('status', PaymentStatus::Pending->value)
            ->sum('amount');
    }

    /** Sisa tagihan yang belum dibayar maupun belum dikirim buktinya. */
    public function unclaimedBalance(): int
    {
        return max(0, $this->balance() - $this->pendingAmount());
    }

    public function isOverdue(): bool
    {
        return $this->status->isOutstanding() && $this->due_date->lt(today());
    }

    /** Ada pembayaran terverifikasi → isi invoice dikunci (hanya catatan & jatuh tempo). */
    public function hasVerifiedPayments(): bool
    {
        return $this->payments()->where('status', PaymentStatus::Verified->value)->exists();
    }

    /** Hitung ulang jumlah terbayar & status dari pembayaran terverifikasi. */
    public function recalculate(): void
    {
        if (in_array($this->status, [InvoiceStatus::Draft, InvoiceStatus::Void], true)) {
            return;
        }

        // Tanpa ORDER BY (relasi payments() memakai latest) agar aman di MySQL ONLY_FULL_GROUP_BY.
        $paid = (int) Payment::query()->where('invoice_id', $this->id)
            ->where('status', PaymentStatus::Verified->value)
            ->sum(DB::raw('amount + withholding_amount'));

        $this->amount_paid = $paid;
        $this->status = match (true) {
            $this->total > 0 && $paid >= $this->total => InvoiceStatus::Paid,
            $paid > 0 => InvoiceStatus::Partial,
            default => InvoiceStatus::Sent,
        };
        $this->paid_at = $this->status === InvoiceStatus::Paid ? ($this->paid_at ?? now()) : null;
        $this->save();
    }
}
