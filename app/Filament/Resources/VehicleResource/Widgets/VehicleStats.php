<?php

namespace App\Filament\Resources\VehicleResource\Widgets;

use App\Enums\VehicleStatus;
use App\Models\Vehicle;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class VehicleStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $count = fn (VehicleStatus $s) => Vehicle::where('status', $s->value)->count();

        return [
            Stat::make('Total Kendaraan', Vehicle::count()),
            Stat::make('Siap Digunakan', $count(VehicleStatus::Ready))->color('success'),
            Stat::make('Sedang Bertugas', $count(VehicleStatus::OnDuty))->color('primary'),
            Stat::make('Perawatan', $count(VehicleStatus::Maintenance))->color('danger'),
        ];
    }
}