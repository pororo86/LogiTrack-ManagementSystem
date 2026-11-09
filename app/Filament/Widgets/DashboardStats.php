<?php

namespace App\Filament\Widgets;

use App\Services\ShipmentMetrics;
use App\Support\Period;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DashboardStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $period = Period::month($this->pageFilters['month'] ?? null);
        $prev = $period->previous();

        $metrics = app(ShipmentMetrics::class);
        $cur = $metrics->forPeriod($period);
        $old = $metrics->forPeriod($prev);
        $against = 'dibanding '.$prev->label();

        return [
            $this->stat('Total Pengiriman', $cur['total'], $old['total'], $against),
            $this->stat('Terkirim', $cur['success'], $old['success'], $against),
            $this->stat('Dalam Perjalanan', $cur['moving'], $old['moving'], $against, neutral: true),
            $this->stat('Terlambat', $cur['late'], $old['late'], $against, upIsGood: false),
        ];
    }

    private function stat(string $label, int $current, int $previous, string $against, bool $upIsGood = true, bool $neutral = false): Stat
    {
        $delta = ShipmentMetrics::delta($current, $previous);
        $stat = Stat::make($label, $current)->description(ShipmentMetrics::deltaText($delta).' '.$against);

        if ($delta['percent'] === null || $delta['percent'] === 0) {
            return $stat->color('gray');
        }

        return $stat
            ->descriptionIcon($delta['percent'] > 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($neutral ? 'primary' : (($delta['percent'] > 0) === $upIsGood ? 'success' : 'danger'));
    }
}