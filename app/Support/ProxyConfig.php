<?php

namespace App\Support;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

final class ProxyConfig
{
    public const HEADERS = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO;

    /**
     * Memasang proksi tepercaya dari config('logitrack.trusted_proxies').
     * Dipanggil dari AppServiceProvider::boot(), setelah .env dan config dimuat.
     * Daftar kosong = tidak ada yang dipercaya (Nginx + PHP-FPM lewat FastCGI).
     */
    public static function apply(): void
    {
        $proxies = array_values(array_filter((array) config('logitrack.trusted_proxies', [])));

        // Selalu mulai dari "tidak ada yang dipercaya". Status proksi bersifat statis dan bisa tertinggal
        // dari permintaan sebelumnya dalam proses yang sama (test, Octane).
        Request::setTrustedProxies([], self::HEADERS);

        if ($proxies === []) {
            TrustProxies::at([]);

            return;
        }

        TrustProxies::at(in_array('*', $proxies, true) ? '*' : $proxies);
        TrustProxies::withHeaders(self::HEADERS);
    }

    /**
     * Bila APP_URL memakai https, semua alamat yang dibuat Laravel (tautan, pengalihan, aset) memakai https,
     * apa pun yang terdeteksi dari permintaan. Mengembalikan true bila dipaksa.
     */
    public static function alignScheme(string $appUrl, string $environment = 'production'): bool
    {
        if ($environment !== 'production') {
            return false;
        }

        if (! str_starts_with(strtolower(trim($appUrl)), 'https://')) {
            return false;
        }

        URL::forceScheme('https');

        return true;
    }
}