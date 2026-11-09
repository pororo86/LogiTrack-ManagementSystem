<?php

namespace App\Filament\Resources\CompanyResource\Widgets;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CompanyStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $customers = fn () => Company::where('type', 'customer');

        return [
            Stat::make('Total Perusahaan', $customers()->count()),
            Stat::make('Aktif', $customers()->where('status', CompanyStatus::Active->value)->count())
                ->color('success'),
            Stat::make('Perlu Verifikasi', $customers()->where('status', CompanyStatus::NeedsVerification->value)->count())
                ->color('warning'),
        ];
    }
}