<?php

namespace App\Sections;

use App\Support\Fields\Field;

class ServicesSection extends SectionType
{
    public function key(): string
    {
        return 'services';
    }

    public function name(): string
    {
        return 'Layanan';
    }

    public function description(): string
    {
        return 'Daftar layanan dengan ikon dan deskripsi.';
    }

    public function icon(): string
    {
        return 'briefcase';
    }

    public function variants(): array
    {
        return [
            'default' => 'Kartu grid',
            'list' => 'Daftar bernomor',
        ];
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60)->half(),
            Field::select('columns', ['3' => '3 kolom', '2' => '2 kolom', '4' => '4 kolom'], 'Kolom (desktop)')->half(),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::textarea('subtitle', 'Deskripsi')->translatable()->max(400),
            Field::repeater('items', [
                Field::icon()->half(),
                Field::text('title', 'Judul')->translatable()->max(80)->half(),
                Field::textarea('description', 'Deskripsi')->translatable()->max(300)->rows(2),
            ], 'Layanan')->maxItems(12)->addLabel('Tambah layanan'),
        ];
    }

    public function defaults(): array
    {
        return [
            'eyebrow' => ['id' => 'Layanan', 'en' => 'Services'],
            'title' => ['id' => 'Apa yang bisa kami bantu', 'en' => 'How we can help'],
            'subtitle' => [
                'id' => 'Dari konsep sampai rilis, kami menangani seluruh proses pembuatan produk digital kamu.',
                'en' => 'From concept to launch, we handle the entire process of building your digital product.',
            ],
            'columns' => '4',
            'items' => [
                ['icon' => 'pen-tool', 'title' => ['id' => 'UI/UX Design', 'en' => 'UI/UX Design'], 'description' => ['id' => 'Riset pengguna, wireframe, dan desain antarmuka yang intuitif.', 'en' => 'User research, wireframes, and intuitive interface design.']],
                ['icon' => 'code', 'title' => ['id' => 'Web Development', 'en' => 'Web Development'], 'description' => ['id' => 'Website dan web app yang cepat, aman, dan mudah dikelola.', 'en' => 'Fast, secure, and easy-to-manage websites and web apps.']],
                ['icon' => 'smartphone', 'title' => ['id' => 'Mobile App', 'en' => 'Mobile App'], 'description' => ['id' => 'Aplikasi Android & iOS dengan pengalaman yang mulus.', 'en' => 'Android & iOS apps with a seamless experience.']],
                ['icon' => 'palette', 'title' => ['id' => 'Brand Identity', 'en' => 'Brand Identity'], 'description' => ['id' => 'Logo, sistem visual, dan panduan brand yang konsisten.', 'en' => 'Logos, visual systems, and consistent brand guidelines.']],
            ],
        ];
    }

    public function settingsDefaults(): array
    {
        return ['anchor' => 'services'];
    }
}
