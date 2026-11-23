<?php

namespace App\Enums;

enum ClientProjectStatus: string
{
    use HasOptions;

    case Planning = 'planning';
    case InProgress = 'in_progress';
    case Testing = 'testing';
    case Revision = 'revision';
    case OnHold = 'on_hold';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planning => 'Perencanaan',
            self::InProgress => 'Dikerjakan',
            self::Testing => 'Tahap uji',
            self::Revision => 'Revisi',
            self::OnHold => 'Ditunda',
            self::Done => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Planning, self::OnHold => 'neutral',
            self::InProgress => 'warning',
            self::Testing => 'info',
            self::Revision => 'accent',
            self::Done => 'success',
            self::Cancelled => 'danger',
        };
    }

    public function isActive(): bool
    {
        return ! in_array($this, [self::Done, self::Cancelled], true);
    }

    /** Padanan status di portfolio publik (Ongoing / On Test / Done). */
    public function portfolioStatus(): ProjectStatus
    {
        return match ($this) {
            self::Done => ProjectStatus::Done,
            self::Testing => ProjectStatus::Testing,
            default => ProjectStatus::Ongoing,
        };
    }
}
