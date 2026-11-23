<?php

namespace App\Services;

use App\Support\Fields\Field;

/**
 * Struktur halaman Pengaturan di admin. Setiap grup disimpan sebagai satu baris di tabel settings.
 */
class SettingsSchema
{
    public const FONTS = [
        'plus-jakarta-sans' => 'Plus Jakarta Sans',
        'inter' => 'Inter',
        'manrope' => 'Manrope',
        'dm-sans' => 'DM Sans',
        'outfit' => 'Outfit',
        'space-grotesk' => 'Space Grotesk',
    ];

    public const RADIUS = [
        'soft' => 'Lembut (default)',
        'sharp' => 'Tegas',
        'round' => 'Bulat',
    ];

    /** @return array<string, array{label: string, icon: string, description: string, fields: list<Field>}> */
    public static function groups(): array
    {
        return [
            'general' => [
                'label' => 'Umum',
                'icon' => 'settings',
                'description' => 'Nama brand, logo, dan tagline.',
                'fields' => [
                    Field::text('site_name', 'Nama brand')->max(60)->required()->default('kodesign')->half(),
                    Field::text('tagline', 'Tagline')->translatable()->max(120)->half(),
                    Field::image('logo', 'Logo (mode terang)')->half()
                        ->help('Opsional. Jika kosong, dipakai public/images/logo_kodesign.png, lalu wordmark teks.'),
                    Field::image('logo_dark', 'Logo (mode gelap)')->half()
                        ->help('Opsional. Jika kosong, dipakai public/images/logo_kodesign_dark.png atau logo terang.'),
                ],
            ],
            'theme' => [
                'label' => 'Tema & Warna',
                'icon' => 'palette',
                'description' => 'Warna brand, font, dan gaya sudut. Berlaku di seluruh situs.',
                'fields' => [
                    Field::color('brand_color', 'Warna brand')->default('#2563eb')->half()
                        ->help('Dipakai untuk tombol, highlight, dan aksen.'),
                    Field::select('default_mode', ['system' => 'Ikuti perangkat', 'light' => 'Terang', 'dark' => 'Gelap'], 'Mode tampilan awal')->half(),
                    Field::select('font', self::FONTS, 'Font')->half(),
                    Field::select('radius', self::RADIUS, 'Gaya sudut')->half(),
                ],
            ],
            'navigation' => [
                'label' => 'Navigasi',
                'icon' => 'menu',
                'description' => 'Menu di header dan footer.',
                'fields' => [
                    Field::repeater('items', [
                        Field::text('label', 'Label')->translatable()->max(40)->half(),
                        Field::url('url', 'Link')->placeholder('#about, /projects, https://…')->half(),
                        Field::toggle('new_tab', 'Buka di tab baru')->half(),
                    ], 'Menu')->maxItems(8)->addLabel('Tambah menu')
                        ->help('Link #anchor akan diarahkan ke section di halaman Home.'),
                    Field::link('cta', 'Tombol di header'),
                ],
            ],
            'contact' => [
                'label' => 'Kontak',
                'icon' => 'mail',
                'description' => 'Info kontak di section Kontak & footer. Email juga menerima notifikasi form.',
                'fields' => [
                    Field::email('email', 'Email')->half(),
                    Field::text('phone', 'Telepon')->max(40)->half(),
                    Field::text('whatsapp', 'WhatsApp')->max(20)->regex('/^[0-9+ ]*$/')->half()
                        ->help('Format: 6281234567890'),
                    Field::url('maps_url', 'Link Google Maps')->half(),
                    Field::textarea('address', 'Alamat')->translatable()->max(300)->rows(2),
                    Field::toggle('notify', 'Kirim email notifikasi saat ada pesan masuk')->default(true),
                ],
            ],
            'chat' => [
                'label' => 'Live Chat',
                'icon' => 'message',
                'description' => 'Widget chat di pojok kanan bawah situs. Pengunjung cukup mengisi nama & email.',
                'fields' => [
                    Field::toggle('enabled', 'Tampilkan widget chat')->default(true),
                    Field::text('title', 'Judul widget')->translatable()->max(60),
                    Field::textarea('welcome', 'Pesan sambutan')->translatable()->max(300)->rows(2),
                    Field::textarea('offline', 'Pesan saat admin offline')->translatable()->max(300)->rows(2),
                    Field::toggle('notify_admin', 'Email ke admin saat ada chat & admin sedang offline')->default(true)
                        ->help('Dikirim ke email di Pengaturan → Kontak. Maksimal 1 email per percakapan tiap 10 menit.'),
                    Field::toggle('notify_visitor', 'Email balasan ke pengunjung saat mereka sudah tidak di situs')->default(true),
                ],
            ],
            'social' => [
                'label' => 'Sosial Media',
                'icon' => 'globe',
                'description' => 'Link profil sosial media (kosongkan yang tidak dipakai).',
                'fields' => [
                    Field::url('instagram', 'Instagram')->half(),
                    Field::url('linkedin', 'LinkedIn')->half(),
                    Field::url('github', 'GitHub')->half(),
                    Field::url('dribbble', 'Dribbble')->half(),
                    Field::url('behance', 'Behance')->half(),
                    Field::url('x', 'X / Twitter')->half(),
                    Field::url('youtube', 'YouTube')->half(),
                    Field::url('tiktok', 'TikTok')->half(),
                ],
            ],
            'footer' => [
                'label' => 'Footer',
                'icon' => 'layout',
                'description' => 'Teks di bagian bawah situs.',
                'fields' => [
                    Field::textarea('description', 'Deskripsi singkat')->translatable()->max(300)->rows(2),
                    Field::text('copyright', 'Teks copyright')->translatable()->max(120)
                        ->help('Gunakan {year} untuk tahun berjalan.'),
                ],
            ],
            'seo' => [
                'label' => 'SEO',
                'icon' => 'search',
                'description' => 'Meta default untuk mesin pencari & preview saat link dibagikan.',
                'fields' => [
                    Field::text('meta_title', 'Judul default')->translatable()->max(70),
                    Field::textarea('meta_description', 'Deskripsi default')->translatable()->max(170)->rows(2),
                    Field::image('og_image', 'Gambar share (1200×630)'),
                ],
            ],
        ];
    }

    /** @return list<Field> */
    public static function fields(string $group): array
    {
        return static::groups()[$group]['fields'] ?? [];
    }

    public static function has(string $group): bool
    {
        return array_key_exists($group, static::groups());
    }

    /** Nilai awal untuk instalasi baru. */
    public static function defaults(): array
    {
        return [
            'general' => [
                'site_name' => 'kodesign',
                'tagline' => ['id' => 'Studio desain & pengembangan digital', 'en' => 'Digital design & development studio'],
            ],
            'theme' => ['brand_color' => '#2563eb', 'default_mode' => 'system', 'font' => 'plus-jakarta-sans', 'radius' => 'soft'],
            'navigation' => [
                'items' => [
                    ['label' => ['id' => 'Tentang', 'en' => 'About'], 'url' => '#about'],
                    ['label' => ['id' => 'Layanan', 'en' => 'Services'], 'url' => '#services'],
                    ['label' => ['id' => 'Project', 'en' => 'Projects'], 'url' => '/projects'],
                    ['label' => ['id' => 'Testimoni', 'en' => 'Testimonials'], 'url' => '#testimonials'],
                    ['label' => ['id' => 'Founder', 'en' => 'Founders'], 'url' => '#founders'],
                ],
                'cta' => ['label' => ['id' => 'Hubungi Kami', 'en' => 'Contact Us'], 'url' => '#contact'],
            ],
            'contact' => [
                'email' => 'hello@kodesign.id',
                'phone' => '+62 812 0000 0000',
                'whatsapp' => '6281200000000',
                'address' => ['id' => 'Jakarta, Indonesia', 'en' => 'Jakarta, Indonesia'],
                'notify' => true,
            ],
            'chat' => [
                'enabled' => true,
                'title' => ['id' => 'Chat dengan kami', 'en' => 'Chat with us'],
                'welcome' => [
                    'id' => 'Halo! 👋 Ada yang bisa kami bantu? Tinggalkan pesan, tim kami akan segera membalas.',
                    'en' => 'Hi there! 👋 How can we help? Leave a message and our team will reply shortly.',
                ],
                'offline' => [
                    'id' => 'Kami sedang offline. Tetap kirim pesan ya — balasan juga akan dikirim ke email kamu.',
                    'en' => 'We’re offline right now. Send us a message anyway — we’ll also reply to your email.',
                ],
                'notify_admin' => true,
                'notify_visitor' => true,
            ],
            'social' => [
                'instagram' => 'https://instagram.com/kodesign',
                'linkedin' => 'https://linkedin.com/company/kodesign',
                'github' => 'https://github.com/kodesign',
            ],
            'footer' => [
                'description' => [
                    'id' => 'Studio desain & pengembangan digital yang membantu brand bertumbuh lewat produk yang dirancang dengan baik.',
                    'en' => 'A digital design & development studio helping brands grow through well-crafted products.',
                ],
                'copyright' => ['id' => '© {year} kodesign. Seluruh hak cipta dilindungi.', 'en' => '© {year} kodesign. All rights reserved.'],
            ],
            'seo' => [
                'meta_title' => ['id' => 'kodesign — Studio Desain & Pengembangan Digital', 'en' => 'kodesign — Digital Design & Development Studio'],
                'meta_description' => [
                    'id' => 'kodesign merancang dan membangun website, aplikasi, dan identitas brand yang rapi, cepat, dan mudah digunakan.',
                    'en' => 'kodesign designs and builds websites, apps, and brand identities that are clean, fast, and easy to use.',
                ],
            ],
        ];
    }
}
