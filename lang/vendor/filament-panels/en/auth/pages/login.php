<?php

// Teks halaman login Filament (hanya tampilan). Hanya mengganti kunci yang disebut di sini;
// kunci yang tidak dikenal versi Filament ini diabaikan, dan sisanya tetap bawaan.
return [
    'title' => 'Masuk',
    'heading' => 'Selamat datang kembali',
    'form' => [
        'email' => ['label' => 'Alamat email'],
        'password' => ['label' => 'Kata sandi'],
        'remember' => ['label' => 'Ingat saya'],
        'actions' => ['authenticate' => ['label' => 'Masuk ke dashboard']],
    ],
    'messages' => [
        'failed' => 'Email atau kata sandi salah.',
    ],
    'notifications' => [
        'throttled' => [
            'title' => 'Terlalu banyak percobaan masuk',
            'body' => 'Coba lagi dalam :seconds detik.',
        ],
    ],
];