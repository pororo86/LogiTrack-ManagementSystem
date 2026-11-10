<?php

namespace App\Filament\Widgets;

use App\Models\Company;
use App\Models\Driver;
use App\Models\Vehicle;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class QuickInfo extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    protected ?string $pollingInterval = null;

    protected function getColumns(): int
    {
        return 1;
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Total Driver', Driver::count()),
            Stat::make('Total Kendaraan', Vehicle::count()),
            Stat::make('Total Perusahaan Tujuan', Company::where('type', 'customer')->count()),
        ];
    }

    protected int|string|array $columnSpan = 1;
}