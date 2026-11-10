<?php

namespace App\Filament\Resources\UserResource\Widgets;

use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class UserStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Total User', User::count()),
            Stat::make('Admin', User::role('admin')->count())->color('primary'),
            Stat::make('Staff', User::role('staff')->count())->color('warning'),
            Stat::make('Driver', User::role('driver')->count())->color('info'),
        ];
    }
}