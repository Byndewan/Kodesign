<?php

namespace App\Sections;

use App\Models\Section;
use App\Models\Testimonial;
use App\Support\Fields\Field;

class TestimonialsSection extends SectionType
{
    public function key(): string
    {
        return 'testimonials';
    }

    public function name(): string
    {
        return 'Testimonial';
    }

    public function description(): string
    {
        return 'Menampilkan testimoni klien dari menu Testimonial.';
    }

    public function icon(): string
    {
        return 'quote';
    }

    public function variants(): array
    {
        return [
            'default' => 'Grid kartu',
            'spotlight' => 'Spotlight (satu per satu)',
        ];
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::textarea('subtitle', 'Deskripsi')->translatable()->max(400),
            Field::number('limit', 'Jumlah maksimal')->min(1)->max(24)->default(6)->half(),
            Field::toggle('featured_only', 'Hanya testimoni unggulan')->half(),
        ];
    }

    public function defaults(): array
    {
        return [
            'eyebrow' => ['id' => 'Testimoni', 'en' => 'Testimonials'],
            'title' => ['id' => 'Apa kata mereka', 'en' => 'What our clients say'],
            'subtitle' => [
                'id' => 'Kepercayaan klien adalah ukuran keberhasilan kami.',
                'en' => 'Our clients’ trust is how we measure success.',
            ],
            'limit' => 6,
            'featured_only' => false,
        ];
    }

    public function settingsDefaults(): array
    {
        return ['anchor' => 'testimonials'];
    }

    public function data(Section $section, array $content): array
    {
        return [
            'testimonials' => Testimonial::query()
                ->visible()
                ->when($content['featured_only'], fn ($q) => $q->where('is_featured', true))
                ->ordered()
                ->limit(max(1, min(24, (int) ($content['limit'] ?: 6))))
                ->get(),
        ];
    }
}
