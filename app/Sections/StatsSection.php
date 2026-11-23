<?php

namespace App\Sections;

use App\Support\Fields\Field;

class StatsSection extends SectionType
{
    public function key(): string
    {
        return 'stats';
    }

    public function name(): string
    {
        return 'Statistik';
    }

    public function description(): string
    {
        return 'Deretan angka besar untuk menonjolkan pencapaian.';
    }

    public function icon(): string
    {
        return 'chart';
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60),
            Field::textarea('title', 'Judul (opsional)')->translatable()->max(200)->rows(2),
            Field::repeater('items', [
                Field::text('value', 'Angka')->max(20)->placeholder('120+')->half(),
                Field::text('label', 'Keterangan')->translatable()->max(60)->half(),
                Field::textarea('description', 'Detail (opsional)')->translatable()->max(200)->rows(2),
            ], 'Angka')->maxItems(6)->addLabel('Tambah angka'),
        ];
    }

    public function defaults(): array
    {
        return [
            'items' => [
                ['value' => '50+', 'label' => ['id' => 'Project selesai', 'en' => 'Projects delivered']],
                ['value' => '30+', 'label' => ['id' => 'Klien aktif', 'en' => 'Active clients']],
                ['value' => '12', 'label' => ['id' => 'Industri', 'en' => 'Industries']],
                ['value' => '4.9/5', 'label' => ['id' => 'Rating rata-rata', 'en' => 'Average rating']],
            ],
        ];
    }

    public function settingsDefaults(): array
    {
        return ['spacing_top' => 'md', 'spacing_bottom' => 'md', 'anchor' => 'stats'];
    }
}
