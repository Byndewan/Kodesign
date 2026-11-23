<?php

namespace App\Enums;

enum QuoteStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Sent => 'Terkirim',
            self::Accepted => 'Diterima',
            self::Declined => 'Ditolak',
            self::Expired => 'Kedaluwarsa',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Sent => 'info',
            self::Accepted => 'success',
            self::Declined => 'danger',
            self::Expired => 'warning',
        };
    }

    /** Masih bisa diterima/ditolak oleh penerima. */
    public function isOpen(): bool
    {
        return $this === self::Sent;
    }
}
