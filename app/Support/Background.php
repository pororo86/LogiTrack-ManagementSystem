<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

final class Background
{
    /**
     * Mengirim job ke antrean tanpa pernah menggagalkan pekerjaan utama.
     * Kegagalan antrean hanya dicatat; pekerjaan utama (mis. menyimpan bukti) tetap berhasil.
     *
     * @param  callable(): mixed  $dispatch
     */
    public static function dispatch(string $label, callable $dispatch): bool
    {
        try {
            $dispatch();

            return true;
        } catch (Throwable $e) {
            Log::warning('queue.dispatch_failed', ['job' => $label, 'error' => $e->getMessage()]);

            return false;
        }
    }
}