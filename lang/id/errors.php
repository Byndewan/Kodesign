<?php

// Pesan untuk pengguna saat terjadi error teknis. Detail teknis tidak pernah ditampilkan;
// pengguna diberi kode referensi untuk dikirim ke tim.
return [
    'server' => [
        'title' => 'Maaf, ada kendala di sistem kami',
        'text' => 'Tim kami sudah otomatis mencatatnya. Kalau masalah ini menghambatmu, kirim kode di bawah ke tim kami supaya bisa segera dicek.',
        'toast' => 'Maaf, ada kendala di sistem kami. Tim kami sudah mencatatnya — kirim kode di bawah bila masalah berlanjut.',
    ],
    'code' => 'Kode error',
    'copy' => 'Salin kode',
    'copied' => 'Tersalin',
    'whatsapp' => 'Kirim ke WhatsApp tim',
    'details' => 'Lihat detail',
    'retry' => 'Coba lagi',
    'home' => [
        'dashboard' => 'Kembali ke dashboard',
        'site' => 'Kembali ke beranda',
    ],
    'whatsapp_message' => 'Halo tim :site, saya mengalami kendala. Kode error: :code (halaman: :url)',

    // Error yang bisa dijelaskan (bukan kerusakan sistem) → tanpa kode referensi.
    'status' => [
        403 => ['title' => 'Akses ditolak', 'text' => 'Kamu tidak punya akses ke halaman atau aksi ini.'],
        404 => ['title' => 'Halaman tidak ditemukan', 'text' => 'Halaman atau data yang kamu cari tidak ada, atau sudah dihapus. Muat ulang halaman sebelumnya untuk melihat data terbaru.'],
        413 => ['title' => 'File terlalu besar', 'text' => 'File yang dikirim melebihi batas. Kembali lalu pilih file yang lebih kecil (maks 10 MB per file).'],
        419 => ['title' => 'Sesi berakhir', 'text' => 'Halaman ini sudah terlalu lama terbuka. Muat ulang halaman lalu coba lagi.'],
        429 => ['title' => 'Terlalu banyak permintaan', 'text' => 'Kamu melakukan terlalu banyak aksi dalam waktu singkat. Tunggu sekitar satu menit lalu coba lagi.'],
        'default' => ['title' => 'Permintaan tidak bisa diproses', 'text' => 'Muat ulang halaman lalu coba lagi.'],
    ],
    'link_expired' => [
        'activation' => 'Link aktivasi sudah kedaluwarsa (berlaku 7 hari). Masukkan email kamu di bawah — kami kirim link baru untuk membuat password.',
        'download' => 'Link unduhan sudah kedaluwarsa. Buka lagi halaman project, lalu klik unduh sekali lagi.',
        'generic' => 'Link sudah kedaluwarsa atau tidak valid. Buka lagi dari halaman sebelumnya.',
    ],
];
