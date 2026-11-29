<?php

use App\Sections\AboutSection;
use App\Sections\ContactSection;
use App\Sections\CtaSection;
use App\Sections\FoundersSection;
use App\Sections\HeroSection;
use App\Sections\ProjectsSection;
use App\Sections\RichTextSection;
use App\Sections\ServicesSection;
use App\Sections\StatsSection;
use App\Sections\TestimonialsSection;

return [

    /*
    | Bahasa yang didukung. Key pertama dipakai sebagai default.
    */
    'locales' => [
        'id' => 'Indonesia',
        'en' => 'English',
    ],

    'default_locale' => 'id',

    /*
    | Daftar tipe section yang tersedia di Page Builder.
    | Tambah section baru: buat class di app/Sections lalu daftarkan di sini.
    */
    'sections' => [
        HeroSection::class,
        AboutSection::class,
        ServicesSection::class,
        ProjectsSection::class,
        StatsSection::class,
        TestimonialsSection::class,
        FoundersSection::class,
        CtaSection::class,
        ContactSection::class,
        RichTextSection::class,
    ],

    /*
    | Logo default. Taruh file kamu di public/images/.
    | Jika file tidak ada, situs otomatis menampilkan wordmark teks.
    */
    'logo' => 'images/logo_codevas.png',
    'logo_dark' => 'images/logo_codevas_dark.png',

    /*
    | Slug yang tidak boleh dipakai halaman dinamis karena bentrok dengan route.
    */
    'reserved_slugs' => ['projects', 'contact', 'admin', 'sitemap', 'uploads', 'build', 'images', 'up'],

    'admin' => [
        'name' => env('ADMIN_NAME', 'Admin Codevas'),
        'email' => env('ADMIN_EMAIL', 'admin@codevas.id'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    /*
    | Realtime (Laravel Reverb). Konfigurasi koneksi untuk browser dikirim saat runtime,
    | jadi mengganti host/port cukup lewat .env tanpa build ulang JS.
    */
    'realtime' => [
        'host' => env('VITE_REVERB_HOST', env('REVERB_HOST')),
        'port' => (int) env('VITE_REVERB_PORT', env('REVERB_PORT', 443)),
        'scheme' => env('VITE_REVERB_SCHEME', env('REVERB_SCHEME', 'https')),
    ],

    'chat' => [
        'enabled' => (bool) env('CHAT_ENABLED', true),
        'attachment_max_kb' => 10240,
        'attachment_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'],
        // Jeda minimal antar email notifikasi chat per percakapan (menit).
        'email_cooldown' => 10,
    ],

    'uploads' => [
        'disk' => 'uploads',
        'max_kb' => 5120,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        'responsive_widths' => [640, 1280],
    ],

    /*
    | Error teknis: pengguna hanya melihat kode referensi (mis. ERR-2611-7KQ3P);
    | detailnya ada di Mode Developer. Data error disimpan selama "retention_days".
    | debug_page=true (hanya bila APP_DEBUG=true) menampilkan halaman debug Laravel untuk developer lokal.
    */
    'errors' => [
        'retention_days' => (int) env('ERROR_RETENTION_DAYS', 90),
        'debug_page' => (bool) env('ERROR_DEBUG_PAGE', false),
        // Email + banner ke developer bila queue worker / cron / Reverb mati > 15 menit. Default: hanya di production.
        'component_alerts' => env('COMPONENT_ALERTS') === null ? null : (bool) env('COMPONENT_ALERTS'),
    ],

    /*
    | Backup harian (database + file upload) ke Google Drive akun khusus backup.
    | File ZIP dienkripsi AES-256 dengan BACKUP_PASSWORD. Simpan password ini DAN APP_KEY di tempat
    | aman (password manager): tanpa keduanya backup tidak bisa dipulihkan.
    */
    'backup' => [
        'password' => env('BACKUP_PASSWORD'),
        'time' => env('BACKUP_TIME', '02:00'),
        'folder' => env('BACKUP_DRIVE_FOLDER', 'codevas-backup'),
        // Simpanan: backup terbaru tiap hari (7), tiap minggu (4), dan tiap bulan (6).
        'keep' => ['daily' => 7, 'weekly' => 4, 'monthly' => 6],
        // Lokasi program mysqldump/mysql (kosong = cari di PATH; tidak ada → dump memakai PHP).
        'mysqldump' => env('BACKUP_MYSQLDUMP_PATH', 'mysqldump'),
        'mysql' => env('BACKUP_MYSQL_PATH', 'mysql'),
        // Backup dianggap terlambat bila backup berhasil terakhir lebih lama dari ini.
        'stale_hours' => 26,
    ],
];
