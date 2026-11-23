<?php

namespace App\Sections;

use App\Models\Founder;
use App\Models\Section;
use App\Support\Fields\Field;

class FoundersSection extends SectionType
{
    public function key(): string
    {
        return 'founders';
    }

    public function name(): string
    {
        return 'Founder';
    }

    public function description(): string
    {
        return 'Profil founder / tim inti dari menu Founder.';
    }

    public function icon(): string
    {
        return 'user';
    }

    public function variants(): array
    {
        return [
            'default' => 'Kartu',
            'split' => 'Profil detail',
        ];
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::textarea('subtitle', 'Deskripsi')->translatable()->max(400),
        ];
    }

    public function defaults(): array
    {
        return [
            'eyebrow' => ['id' => 'Founder', 'en' => 'Founders'],
            'title' => ['id' => 'Orang di balik kodesign', 'en' => 'The people behind kodesign'],
            'subtitle' => [
                'id' => 'Kami menggabungkan desain, teknologi, dan strategi untuk membangun produk yang berdampak.',
                'en' => 'We combine design, technology, and strategy to build products that make an impact.',
            ],
        ];
    }

    public function settingsDefaults(): array
    {
        return ['anchor' => 'founders'];
    }

    public function data(Section $section, array $content): array
    {
        return ['founders' => Founder::query()->visible()->ordered()->get()];
    }
}
