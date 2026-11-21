<?php

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],

    // Aplikasi Flutter native TIDAK memakai CORS. Daftar ini hanya untuk browser:
    // dashboard di domain lain, atau Flutter web. Kosong = tidak ada asal lain yang boleh.
    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
    ))),

    // Pengembangan saja: localhost dan 127.0.0.1 pada port mana pun (Flutter web memakai port acak).
    'allowed_origins_patterns' => env('CORS_ALLOW_LOCALHOST', false)
        ? ['#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#']
        : [],

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Requested-With', 'X-XSRF-TOKEN'],

    'exposed_headers' => [],

    'max_age' => 600,

    // Autentikasi API memakai token Bearer, bukan cookie, jadi kredensial lintas-asal tidak diperlukan.
    'supports_credentials' => false,
];