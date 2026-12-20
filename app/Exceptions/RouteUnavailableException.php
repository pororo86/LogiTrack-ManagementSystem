<?php

namespace App\Exceptions;

use RuntimeException;

/** Layanan rute (ORS) belum dikonfigurasi atau sedang tidak bisa dipakai. */
class RouteUnavailableException extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self('Layanan rute belum dikonfigurasi (ORS_API_KEY kosong).');
    }

    public static function failed(string $reason): self
    {
        return new self('Layanan rute sedang tidak tersedia: '.$reason);
    }
}
