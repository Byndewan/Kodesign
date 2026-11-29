<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use App\Models\Concerns\HasLineItems;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Penawaran harga — bisa untuk lead (belum jadi klien) maupun klien yang sudah ada. */
class Quote extends Model
{
    use Concerns\Audited;
    use HasLineItems;

    protected $fillable = [
        'number', 'lead_id', 'client_id', 'client_project_id', 'title', 'recipient_name', 'recipient_email', 'recipient_company',
        'locale', 'issue_date', 'valid_until', 'status', 'items', 'subtotal', 'discount', 'ppn_rate', 'ppn_amount', 'total',
        'notes', 'terms', 'token', 'sent_at', 'viewed_at', 'responded_at', 'accepted_by_name', 'decline_reason', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'items' => 'array',
            'subtotal' => 'integer',
            'discount' => 'integer',
            'ppn_rate' => 'float',
            'ppn_amount' => 'integer',
            'total' => 'integer',
            'issue_date' => 'date',
            'valid_until' => 'date',
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Quote $quote) {
            $quote->token ??= Str::random(48);
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** Nomor untuk ditampilkan (draf belum bernomor). */
    public function displayNumber(): string
    {
        return $this->number ?? 'DRAFT-Q'.$this->id;
    }

    /** Link publik untuk penerima (tanpa login) — token acak 48 karakter. */
    public function publicUrl(): string
    {
        return route('quotes.public', $this->token);
    }

    public function isExpired(): bool
    {
        return $this->status === QuoteStatus::Sent && $this->valid_until && $this->valid_until->endOfDay()->isPast();
    }
}
