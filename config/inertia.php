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

    // Test memastikan setiap komponen yang dirender benar-benar ada filenya.
    'testing' => [
        'ensure_pages_exist' => true,
    ],
];
