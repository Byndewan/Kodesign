<?php

/*
| Override sebagian konfigurasi Inertia (sisanya memakai default paket).
| Halaman Vue ada di resources/js/inertia/Pages.
*/
return [
    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/inertia/Pages')],
        'extensions' => ['vue'],
    ],

    // Halaman back-office & portal dirender di browser (tidak perlu SEO), jadi SSR dimatikan.
    // Default paket = aktif → setiap muat halaman penuh mencoba menghubungi server SSR yang
    // tidak ada dan menunggu koneksinya gagal (+150–200 ms per halaman).
    // Blok ini harus lengkap: konfigurasi paket hanya digabung di level teratas.
    'ssr' => [
        'enabled' => (bool) env('INERTIA_SSR_ENABLED', false),
        'runtime' => env('INERTIA_SSR_RUNTIME', 'node'),
        'ensure_runtime_exists' => (bool) env('INERTIA_SSR_ENSURE_RUNTIME_EXISTS', false),
        'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),
        'hot_url' => env('INERTIA_SSR_HOT_URL'),
        'timeout' => env('INERTIA_SSR_TIMEOUT'),
        'ensure_bundle_exists' => (bool) env('INERTIA_SSR_ENSURE_BUNDLE_EXISTS', true),
        'throw_on_error' => (bool) env('INERTIA_SSR_THROW_ON_ERROR', false),
    ],

    // Test memastikan setiap komponen yang dirender benar-benar ada filenya.
    'testing' => [
        'ensure_pages_exist' => true,
    ],
];
