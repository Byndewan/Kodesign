<?php

namespace App\Enums;

/** Helper bersama untuk enum bisnis: label, warna badge, dan daftar opsi untuk frontend. */
trait HasOptions
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<array{value: string, label: string, tone: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => $case->toArray(), self::cases());
    }

    /** @return array{value: string, label: string, tone: string} */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label(), 'tone' => $this->tone()];
    }
}
