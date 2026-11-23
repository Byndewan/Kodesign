<?php

namespace App\Enums;

enum RequestType: string
{
    use HasOptions;

    case Revision = 'revision';
    case Feature = 'feature';
    case Bug = 'bug';
    case Question = 'question';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Revision => 'Revisi',
            self::Feature => 'Fitur baru',
            self::Bug => 'Bug / error',
            self::Question => 'Pertanyaan',
            self::Other => 'Lainnya',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Bug => 'danger',
            self::Feature => 'accent',
            self::Question => 'info',
            default => 'neutral',
        };
    }
}
