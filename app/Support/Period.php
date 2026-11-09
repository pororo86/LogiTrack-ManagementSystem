<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Satu bulan kalender dalam WIB, dengan batas UTC untuk query database. */
final class Period
{
    public const TZ = 'Asia/Jakarta';

    private function __construct(
        public readonly string $ym,
        public readonly Carbon $local,   // awal bulan, WIB
        public readonly Carbon $start,   // awal bulan, UTC
        public readonly Carbon $end,     // akhir bulan, UTC
    ) {
    }

    /** "2026-11". Nilai tidak valid diganti bulan berjalan. */
    public static function month(?string $ym = null): self
    {
        if ($ym === null || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) {
            $ym = now(self::TZ)->format('Y-m');
        }

        $local = Carbon::createFromFormat('Y-m-d', $ym.'-01', self::TZ)->startOfDay();

        return new self($ym, $local, $local->copy()->utc(), $local->copy()->endOfMonth()->utc());
    }

    public function previous(): self
    {
        return self::month($this->local->copy()->subMonthNoOverflow()->format('Y-m'));
    }

    public function label(): string
    {
        return $this->local->copy()->locale('id')->translatedFormat('F Y');
    }

    /** Hari terakhir (WIB) untuk grafik: hari ini bila bulan berjalan, selain itu akhir bulan. */
    public function lastDay(): Carbon
    {
        $endOfMonth = $this->local->copy()->endOfMonth()->startOfDay();
        $today = now(self::TZ)->startOfDay();

        return ($today->lt($endOfMonth) && $today->gte($this->local)) ? $today : $endOfMonth;
    }
}