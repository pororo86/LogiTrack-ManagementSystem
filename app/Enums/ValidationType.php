<?php

namespace App\Enums;

enum ValidationType: string
{
    case ReadyToShip = 'ready_to_ship';
    case Loading = 'loading';
    case Loaded = 'loaded';
    case Departure = 'departure';   // berangkat setelah bongkar (lanjut / ke warehouse)
    case Arrived = 'arrived';
    case Unloading = 'unloading';
    case Unloaded = 'unloaded';
    case Warehouse = 'warehouse';

    /** Tipe yang wajib berada dalam radius tujuan. */
    public function needsGeofence(): bool
    {
        return in_array($this, [self::Arrived, self::Unloaded, self::Warehouse], true);
    }

    /** Tipe yang wajib membawa foto. Loading/unloading opsional. */
    public function photoRequired(): bool
    {
        return ! in_array($this, [self::Loading, self::Unloading], true);
    }

        public function label(): string
    {
        return match ($this) {
            self::ReadyToShip => 'Siap Kirim',
            self::Loading => 'Proses Muat',
            self::Loaded => 'Selesai Muat',
            self::Departure => 'Berangkat ke Tujuan Berikutnya',
            self::Arrived => 'Tiba di Lokasi',
            self::Unloading => 'Proses Bongkar',
            self::Unloaded => 'Selesai Bongkar',
            self::Warehouse => 'Tiba di Warehouse',
        };
    }
}