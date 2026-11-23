<?php

namespace App\Enums;

enum TaskStatus: string
{
    use HasOptions;

    case Todo = 'todo';
    case Doing = 'doing';
    case Review = 'review';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'To do',
            self::Doing => 'Dikerjakan',
            self::Review => 'Review',
            self::Done => 'Selesai',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Todo => 'neutral',
            self::Doing => 'warning',
            self::Review => 'info',
            self::Done => 'success',
        };
    }
}
