<?php

namespace App\Sections;

use App\Models\Section;
use App\Services\Settings;
use App\Support\Fields\Field;

class ContactSection extends SectionType
{
    public function key(): string
    {
        return 'contact';
    }

    public function name(): string
    {
        return 'Kontak';
    }

    public function description(): string
    {
        return 'Form kontak + info kontak dari menu Pengaturan.';
    }

    public function icon(): string
    {
        return 'mail';
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::textarea('subtitle', 'Deskripsi')->translatable()->max(400),
            Field::toggle('show_info', 'Tampilkan info kontak')->default(true)->half(),
            Field::toggle('show_form', 'Tampilkan form kontak')->default(true)->half(),
        ];
    }

    public function defaults(): array
    {
        return [
            'eyebrow' => ['id' => 'Kontak', 'en' => 'Contact'],
            'title' => ['id' => 'Mari bekerja sama', 'en' => 'Let’s work together'],
            'subtitle' => [
                'id' => 'Isi form di bawah atau hubungi kami langsung. Kami senang mendengar ide kamu.',
                'en' => 'Fill in the form below or reach us directly. We’d love to hear your idea.',
            ],
            'show_info' => true,
            'show_form' => true,
        ];
    }

    public function settingsDefaults(): array
    {
        return ['anchor' => 'contact'];
    }

    public function data(Section $section, array $content): array
    {
        $settings = app(Settings::class);

        return [
            'contact' => $settings->resolved('contact'),
            'socials' => $settings->socialLinks(),
        ];
    }
}
