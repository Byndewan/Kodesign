<?php

namespace App\Enums;

enum RequestStatus: string
{
    use HasOptions;

    case Open = 'open';
    case Reviewing = 'reviewing';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Baru',
            self::Reviewing => 'Ditinjau',
            self::InProgress => 'Dikerjakan',
            self::Done => 'Selesai',
            self::Rejected => 'Ditolak',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Open => 'info',
            self::Reviewing => 'accent',
            self::InProgress => 'warning',
            self::Done => 'success',
            self::Rejected => 'danger',
        };
    }

    public function isResolved(): bool
    {
        return in_array($this, [self::Done, self::Rejected], true);
    }
}
