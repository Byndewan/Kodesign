<?php

/*
| Route Laravel yang tersedia di JavaScript (Ziggy), dibatasi per area agar
| portal klien tidak menerima daftar route back-office.
*/
return [
    'groups' => [
        'app' => ['app.*', 'admin.*', 'home', 'portal.login'],
        'portal' => ['portal.*', 'quotes.public*', 'home'],
    ],
];
