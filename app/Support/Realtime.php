<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class Realtime
{
    /**
     * Menyiarkan setelah transaksi database yang sedang berjalan SELESAI TERSIMPAN.
     * Di luar transaksi, langsung dijalankan. Galat tidak pernah keluar dari sini.
     *
     * @param  callable(): mixed  $emit
     */
    public static function afterCommit(string $label, callable $emit): void
    {
        if (! config('logitrack.realtime.enabled', true)) {
            return;
        }

        DB::afterCommit(fn () => self::run($label, $emit));
    }

    /**
     * Menyiarkan sekarang juga. Mengembalikan false bila dimatikan atau gagal.
     *
     * @param  callable(): mixed  $emit
     */
    public static function emit(string $label, callable $emit): bool
    {
        if (! config('logitrack.realtime.enabled', true)) {
            return false;
        }

        return self::run($label, $emit);
    }

    /** Reverb mati tidak boleh menggagalkan pekerjaan utama; hanya dicatat. */
    private static function run(string $label, callable $emit): bool
    {
        try {
            $emit();

            return true;
        } catch (Throwable $e) {
            Log::warning('realtime.broadcast_failed', ['event' => $label, 'error' => $e->getMessage()]);

            return false;
        }
    }
}