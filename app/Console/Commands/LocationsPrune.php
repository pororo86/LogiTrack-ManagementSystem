<?php

namespace App\Console\Commands;

use App\Models\DriverLocation;
use Illuminate\Console\Command;

class LocationsPrune extends Command
{
    public const BATCH = 5000;

    protected $signature = 'logitrack:locations-prune
        {--days= : Simpan riwayat selama N hari (bawaan: LOCATION_RETENTION_DAYS)}
        {--dry-run : Hanya menghitung, tidak menghapus}';

    protected $description = 'Menghapus riwayat lokasi driver yang lebih lama dari batas simpan';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('logitrack.retention.locations_days', 90));

        if ($days < 7) {
            $this->error('Batas simpan minimal 7 hari (jejak pengiriman yang baru selesai masih dibutuhkan).');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $total = DriverLocation::where('recorded_at', '<', $cutoff)->count();

        if ($this->option('dry-run')) {
            $this->info("[SIMULASI] {$total} titik lebih lama dari {$days} hari akan dihapus.");

            return self::SUCCESS;
        }

        $deleted = 0;

        while (true) {
            $ids = DriverLocation::where('recorded_at', '<', $cutoff)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += DriverLocation::whereIn('id', $ids)->delete();
        }

        $this->info("{$deleted} titik lebih lama dari {$days} hari dihapus.");

        return self::SUCCESS;
    }
}