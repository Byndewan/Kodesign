<?php

namespace App\Sections;

use App\Support\Fields\Field;

class HeroSection extends SectionType
{
    public function key(): string
    {
        return 'hero';
    }

    public function name(): string
    {
        return 'Hero';
    }

    public function description(): string
    {
        return 'Bagian pembuka: headline, deskripsi singkat, dan tombol aksi.';
    }

    public function icon(): string
    {
        return 'sparkles';
    }

    public function variants(): array
    {
        return [
            'default' => 'Tengah',
            'split' => 'Split + gambar',
            'minimal' => 'Minimal (rata kiri, besar)',
        ];
    }

    public function fields(): array
    {
        return [
            Field::text('badge', 'Badge kecil')->translatable()->max(80),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::text('highlight', 'Kata yang di-highlight')->translatable()->max(80)
                ->help('Potongan kata dari judul yang diberi warna brand. Harus sama persis dengan teks di judul.'),
            Field::textarea('subtitle', 'Deskripsi')->translatable()->max(400),
            Field::link('primary_cta', 'Tombol utama'),
            Field::link('secondary_cta', 'Tombol kedua'),
            Field::image('image', 'Gambar')->help('Dipakai di variant Split dan Tengah (di bawah teks).'),
        ];
    }

    public function defaults(): array
    {
        return [
            'badge' => ['id' => 'Studio desain & pengembangan digital', 'en' => 'Digital design & development studio'],
            'title' => [
                'id' => 'Kami merancang dan membangun produk digital yang bermakna',
                'en' => 'We design and build digital products that matter',
            ],
            'highlight' => ['id' => 'produk digital', 'en' => 'digital products'],
            'subtitle' => [
                'id' => 'kodesign membantu brand dan startup mengubah ide menjadi website, aplikasi, dan sistem yang rapi, cepat, dan mudah digunakan.',
                'en' => 'kodesign helps brands and startups turn ideas into websites, apps, and systems that are clean, fast, and easy to use.',
            ],
            'primary_cta' => ['label' => ['id' => 'Lihat Project', 'en' => 'View Projects'], 'url' => '#projects'],
            'secondary_cta' => ['label' => ['id' => 'Hubungi Kami', 'en' => 'Contact Us'], 'url' => '#contact'],
        ];
    }

    public function settingsDefaults(): array
    {
        return ['spacing_top' => 'xl', 'spacing_bottom' => 'lg', 'align' => 'center', 'anchor' => 'home'];
    }
}
