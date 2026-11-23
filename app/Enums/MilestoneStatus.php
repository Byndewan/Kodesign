<?php

namespace App\Enums;

enum MilestoneStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Review = 'review';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Belum mulai',
            self::InProgress => 'Dikerjakan',
            self::Review => 'Menunggu persetujuan klien',
            self::Approved => 'Disetujui',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'neutral',
            self::InProgress => 'warning',
            self::Review => 'info',
            self::Approved => 'success',
        };
    }
}
