<?php

namespace App\Filament\Resources\ShipmentResource\Widgets;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ShipmentStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $start = now('Asia/Jakarta')->startOfMonth()->utc();
        $end = now('Asia/Jakarta')->endOfMonth()->utc();
        $thisMonth = fn () => Shipment::whereBetween('created_at', [$start, $end]);

        return [
            Stat::make('Total Pengiriman', $thisMonth()->count())
                ->description('Bulan ini'),
            Stat::make('Dalam Perjalanan', Shipment::active()->count())
                ->description('Aktif')
                ->color('warning'),
            Stat::make('Terkirim', $thisMonth()->where('status', ShipmentStatus::Completed->value)->count())
                ->description('Bulan ini')
                ->color('success'),
            Stat::make('Terlambat', Shipment::displayStatus('Terlambat')->count())
                ->description('Perlu perhatian')
                ->color('danger'),
        ];
    }
}