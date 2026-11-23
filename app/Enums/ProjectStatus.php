<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Ongoing = 'ongoing';
    case Testing = 'testing';
    case Done = 'done';

    public function label(): string
    {
        return __('site.status.'.$this->value);
    }

    /** Label admin (selalu bahasa Indonesia). */
    public function adminLabel(): string
    {
        return match ($this) {
            self::Ongoing => 'Ongoing (Berjalan)',
            self::Testing => 'On Test (Tahap Uji)',
            self::Done => 'Done (Selesai)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<string, string> */
    public static function adminOptions(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->adminLabel();
        }

        return $options;
    }
}
