<?php

namespace App\Models;

use App\Enums\AccountType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Akun buku besar (bagan akun). Akun ber-system_key dipakai jurnal otomatis & tidak bisa dihapus. */
class Account extends Model
{
    use Concerns\Audited;

    protected $fillable = ['code', 'name', 'type', 'system_key', 'is_cash', 'taxable_turnover', 'is_active', 'description'];

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'is_cash' => 'boolean',
            'taxable_turnover' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeCash(Builder $query): void
    {
        $query->where('is_cash', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('code');
    }

    public function label(): string
    {
        return "{$this->code} · {$this->name}";
    }

    /** Saldo dengan tanda sesuai saldo normal akun. */
    public function signedBalance(int $debit, int $credit): int
    {
        return $this->type->isDebitNormal() ? $debit - $credit : $credit - $debit;
    }
}
