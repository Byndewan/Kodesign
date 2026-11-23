<?php

namespace App\Sections;

use App\Support\Fields\Field;

class AboutSection extends SectionType
{
    public function key(): string
    {
        return 'about';
    }

    public function name(): string
    {
        return 'About';
    }

    public function description(): string
    {
        return 'Cerita brand, gambar, angka pencapaian, dan nilai-nilai.';
    }

    public function icon(): string
    {
        return 'users';
    }

    public function variants(): array
    {
        return [
            'default' => 'Split teks & gambar',
            'centered' => 'Tengah',
        ];
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60)->half(),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::richtext('body', 'Isi')->translatable(),
            Field::image('image', 'Gambar'),
            Field::repeater('stats', [
                Field::text('value', 'Angka')->max(20)->placeholder('50+')->half(),
                Field::text('label', 'Keterangan')->translatable()->max(60)->half(),
            ], 'Angka pencapaian')->maxItems(4)->addLabel('Tambah angka'),
            Field::repeater('values', [
                Field::icon()->half(),
                Field::text('title', 'Judul')->translatable()->max(80)->half(),
                Field::textarea('description', 'Deskripsi')->translatable()->max(300)->rows(2),
            ], 'Nilai / keunggulan')->maxItems(6)->addLabel('Tambah nilai'),
            Field::link('cta', 'Tombol (opsional)'),
        ];
    }

    public function defaults(): array
    {
        return [
            'eyebrow' => ['id' => 'Tentang Kami', 'en' => 'About Us'],
            'title' => [
                'id' => 'Studio kecil dengan standar kualitas yang besar',
                'en' => 'A small studio with big quality standards',
            ],
            'body' => [
                'id' => '<p>kodesign adalah studio digital yang fokus pada desain dan pengembangan produk. Kami percaya produk yang baik lahir dari pemahaman yang dalam tentang pengguna, proses yang transparan, dan perhatian pada detail.</p><p>Dari riset, desain antarmuka, hingga pengembangan dan peluncuran, kami bekerja sebagai partner yang ikut memikirkan tujuan bisnis kamu.</p>',
                'en' => '<p>kodesign is a digital studio focused on product design and development. We believe great products come from a deep understanding of users, a transparent process, and attention to detail.</p><p>From research and interface design to development and launch, we work as a partner who cares about your business goals.</p>',
            ],
            'stats' => [
                ['value' => '50+', 'label' => ['id' => 'Project selesai', 'en' => 'Projects delivered']],
                ['value' => '5+', 'label' => ['id' => 'Tahun pengalaman', 'en' => 'Years of experience']],
                ['value' => '98%', 'label' => ['id' => 'Klien puas', 'en' => 'Happy clients']],
            ],
            'values' => [
                [
                    'icon' => 'target',
                    'title' => ['id' => 'Fokus pada tujuan', 'en' => 'Goal-focused'],
                    'description' => ['id' => 'Setiap keputusan desain berangkat dari tujuan bisnis dan kebutuhan pengguna.', 'en' => 'Every design decision starts from business goals and user needs.'],
                ],
                [
                    'icon' => 'layers',
                    'title' => ['id' => 'Detail yang rapi', 'en' => 'Crafted details'],
                    'description' => ['id' => 'Kami memperhatikan hal kecil yang membuat produk terasa matang.', 'en' => 'We care about the small things that make a product feel polished.'],
                ],
                [
                    'icon' => 'zap',
                    'title' => ['id' => 'Cepat & terukur', 'en' => 'Fast & measurable'],
                    'description' => ['id' => 'Proses iteratif dengan progres yang jelas di setiap tahap.', 'en' => 'An iterative process with clear progress at every stage.'],
                ],
            ],
        ];
    }

    public function settingsDefaults(): array
    {
        return ['anchor' => 'about'];
    }
}
