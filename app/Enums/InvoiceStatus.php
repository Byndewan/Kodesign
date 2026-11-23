<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Sent = 'sent';
    case Partial = 'partial';
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Sent => 'Belum dibayar',
            self::Partial => 'Dibayar sebagian',
            self::Paid => 'Lunas',
            self::Void => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Sent => 'info',
            self::Partial => 'warning',
            self::Paid => 'success',
            self::Void => 'danger',
        };
    }

    /** Sudah diterbitkan & masih ada tagihan. */
    public function isOutstanding(): bool
    {
        return in_array($this, [self::Sent, self::Partial], true);
    }

    /** Terlihat oleh klien (draf tidak). */
    public function isIssued(): bool
    {
        return $this !== self::Draft;
    }
}
