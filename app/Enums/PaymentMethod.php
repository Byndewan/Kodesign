<?php

namespace App\Enums;

/** Semua pembayaran manual: transfer bank, transfer e-wallet, atau QRIS. */
enum PaymentMethod: string
{
    use HasOptions;

    case Bank = 'bank';
    case Ewallet = 'ewallet';
    case Qris = 'qris';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Transfer bank',
            self::Ewallet => 'E-wallet',
            self::Qris => 'QRIS',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Bank => 'info',
            self::Ewallet => 'accent',
            self::Qris => 'neutral',
        };
    }
}
