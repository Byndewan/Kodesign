<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\URL;

/** Pembayaran manual atas invoice (bukti transfer diunggah klien atau dicatat tim). */
class Payment extends Model
{
    use Concerns\Audited;

    /** Bukti transfer disimpan privat (storage/app/private). */
    public const DISK = 'local';

    protected $fillable = [
        'number', 'invoice_id', 'client_id', 'amount', 'withholding_amount', 'withholding_type', 'method', 'payment_account_id', 'paid_at',
        'reference', 'proof_path', 'proof_name', 'status', 'notes', 'rejection_reason', 'verified_by', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'withholding_amount' => 'integer',
            'paid_at' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class, 'payment_account_id');
    }

    public function submittedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** Total yang melunasi invoice (kas + PPh 23 yang dipotong). */
    public function settledAmount(): int
    {
        return (int) $this->amount + (int) $this->withholding_amount;
    }

    /** Link bukti transfer (bertanda tangan, 12 jam) — hanya dibuat untuk pihak yang berhak. */
    public function proofUrl(): ?string
    {
        return $this->proof_path
            ? URL::temporarySignedRoute('billing.proof', now()->addHours(12), ['payment' => $this->id])
            : null;
    }
}
