<?php

namespace App\Enums;

enum AccountType: string
{
    use HasOptions;

    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Expense = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Aset',
            self::Liability => 'Kewajiban',
            self::Equity => 'Ekuitas',
            self::Revenue => 'Pendapatan',
            self::Expense => 'Beban',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Asset => 'info',
            self::Liability => 'warning',
            self::Equity => 'accent',
            self::Revenue => 'success',
            self::Expense => 'danger',
        };
    }

    /** Saldo normal di sisi debit (aset & beban) atau kredit (kewajiban, ekuitas, pendapatan). */
    public function isDebitNormal(): bool
    {
        return in_array($this, [self::Asset, self::Expense], true);
    }

    /** Prefix kode akun (1-xxxx aset, 2-xxxx kewajiban, …). */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Asset => '1',
            self::Liability => '2',
            self::Equity => '3',
            self::Revenue => '4',
            self::Expense => '5',
        };
    }
}
