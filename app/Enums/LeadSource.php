<?php

namespace App\Enums;

enum LeadSource: string
{
    use HasOptions;

    case Chat = 'chat';
    case Contact = 'contact';
    case Referral = 'referral';
    case Social = 'social';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Chat => 'Live chat',
            self::Contact => 'Form kontak',
            self::Referral => 'Referensi',
            self::Social => 'Sosial media',
            self::Manual => 'Input manual',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Chat, self::Contact => 'info',
            self::Referral => 'success',
            self::Social => 'accent',
            self::Manual => 'neutral',
        };
    }
}
