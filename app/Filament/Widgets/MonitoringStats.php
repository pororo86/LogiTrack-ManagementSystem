<?php

namespace App\Filament\Widgets;

use App\Enums\VehicleStatus;
use App\Models\Vehicle;
use App\Services\ShipmentMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Kondisi saat ini (bukan per periode). */
class MonitoringStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        $live = app(ShipmentMetrics::class)->live();

        return [
            Stat::make('Kendaraan Aktif', Vehicle::where('status', '!=', VehicleStatus::Maintenance->value)->count())
                ->color('success'),
            Stat::make('Dalam Perjalanan', $live['moving'])->color('primary'),
            Stat::make('Menunggu', $live['waiting'])->color('warning'),
            Stat::make('Terlambat', $live['late'])->color('danger'),
        ];
    }
}