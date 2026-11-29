<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/** Pengeluaran (beban) — otomatis dijurnal: Dr Beban / Cr Kas-Bank. */
class Expense extends Model
{
    use Concerns\Audited;

    public const DISK = 'local';

    protected $fillable = [
        'number', 'date', 'account_id', 'paid_from_account_id', 'amount', 'vendor', 'description',
        'client_project_id', 'attachment_path', 'attachment_name', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'integer'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function paidFrom(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachmentUrl(): ?string
    {
        return $this->attachment_path
            ? URL::temporarySignedRoute('accounting.attachment', now()->addHours(12), ['expense' => $this->id])
            : null;
    }
}
