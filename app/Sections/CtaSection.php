<?php

namespace App\Sections;

use App\Support\Fields\Field;

class CtaSection extends SectionType
{
    public function key(): string
    {
        return 'cta';
    }

    public function name(): string
    {
        return 'Call to Action';
    }

    public function description(): string
    {
        return 'Ajakan singkat dengan tombol, biasanya sebelum footer.';
    }

    public function icon(): string
    {
        return 'rocket';
    }

    public function variants(): array
    {
        return [
            'default' => 'Panel',
            'banner' => 'Banner penuh',
        ];
    }

    public function fields(): array
    {
        return [
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::textarea('subtitle', 'Deskripsi')->translatable()->max(400),
            Field::link('primary_cta', 'Tombol utama'),
            Field::link('secondary_cta', 'Tombol kedua'),
        ];
    }

    public function defaults(): array
    {
        return [
            'title' => ['id' => 'Punya ide yang ingin diwujudkan?', 'en' => 'Have an idea you want to build?'],
            'subtitle' => [
                'id' => 'Ceritakan kebutuhan kamu. Kami akan membalas dalam 1×24 jam kerja.',
                'en' => 'Tell us what you need. We’ll get back to you within one business day.',
            ],
            'primary_cta' => ['label' => ['id' => 'Mulai Diskusi', 'en' => 'Start a Conversation'], 'url' => '#contact'],
            'secondary_cta' => ['label' => ['id' => 'Lihat Project', 'en' => 'See Projects'], 'url' => '/projects'],
        ];
    }

    public function settingsDefaults(): array
    {
        return ['spacing_top' => 'md', 'spacing_bottom' => 'md', 'align' => 'center', 'anchor' => 'cta'];
    }
}
