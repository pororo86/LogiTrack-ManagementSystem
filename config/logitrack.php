<?php

return [
    'shipment_prefix' => env('SHIPMENT_PREFIX', 'INV'),

    'trusted_proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('TRUSTED_PROXIES', ''))
    ))),

    'gps' => [
        'radius' => (int) env('GPS_VALIDATION_RADIUS', 150),     // meter
        'max_accuracy' => (int) env('MAX_GPS_ACCURACY', 100),    // meter
        'max_age_seconds' => (int) env('GPS_MAX_AGE_SECONDS', 900),
        'max_age_queued_seconds' => (int) env('GPS_MAX_AGE_QUEUED_SECONDS', 21600),   // 6 jam, untuk antrean offline
    ],

    'location_interval_seconds' => (int) env('LOCATION_INTERVAL_SECONDS', 10),
    'driver_stale_after_seconds' => (int) env('DRIVER_STALE_AFTER_SECONDS', 60),

        'location' => [
        'min_interval_seconds' => (int) env('LOCATION_MIN_INTERVAL_SECONDS', 5),
        'max_speed_ms' => (int) env('LOCATION_MAX_SPEED_MS', 55),
        'stationary_meters' => (int) env('LOCATION_STATIONARY_METERS', 5),
        'stationary_seconds' => (int) env('LOCATION_STATIONARY_SECONDS', 60),
    ],

    'photo' => [
        'disk' => env('PHOTO_DISK', 'local'),
        'max_kb' => (int) env('PHOTO_MAX_KB', 2048),
        'accel_redirect' => env('PHOTO_ACCEL_REDIRECT', ''),
        // Disk S3/R2: lama link foto sementara berlaku (menit).
        'signed_url_minutes' => (int) env('PHOTO_SIGNED_URL_MINUTES', 5),
    ],

    'report' => [
        'disk' => env('REPORT_DISK', 'local'),
    ],

        'realtime' => [
        'enabled' => (bool) env('REALTIME_ENABLED', true),
        // Alamat yang dipakai browser admin (bisa berbeda dari alamat server PHP ke Reverb).
        'host' => env('REVERB_CLIENT_HOST', '127.0.0.1'),
        'port' => (int) env('REVERB_CLIENT_PORT', 8080),
        'scheme' => env('REVERB_CLIENT_SCHEME', 'http'),
    ],

        'security' => [
        // Hanya dikirim lewat HTTPS. Mulai kecil (300 detik), naikkan ke 31536000 setelah HTTPS stabil:
        // browser mengingat nilainya, jadi nilai besar yang salah sulit ditarik kembali.
        'hsts' => (bool) env('SECURITY_HSTS', false),
        'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 300),

        // report-only (hanya melaporkan di konsol browser) | enforce | off
        'csp' => (string) env('SECURITY_CSP', 'report-only'),
    ],

        // Tampilan login bergaya desain di /admin/login (hanya tampilan). false = tampilan Filament bawaan.
    'login_theme' => (bool) env('LOGIN_THEME', true),
    'brand' => [
        'base' => null,   // null = folder public/ (diubah hanya oleh test)
        'logo_light' => env('BRAND_LOGO_LIGHT', 'images/logo-light.svg'),
        'logo_dark' => env('BRAND_LOGO_DARK', 'images/logo-dark.svg'),
        'favicon' => env('BRAND_FAVICON', 'images/favicon.svg'),
        'logo_height' => env('BRAND_LOGO_HEIGHT', '2.25rem'),
        'logo_has_name' => (bool) env('BRAND_LOGO_HAS_NAME', true),   // false bila logo hanya simbol
    ],
];