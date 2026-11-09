<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MonitoringStats;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class Monitoring extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?string $navigationLabel = 'Monitoring';

    protected static ?string $title = 'Monitoring Live Map';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.monitoring';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can('monitoring.view');
    }

    public function getSubheading(): ?string
    {
        return 'Pantau lokasi driver dan status kendaraan dari sinkronisasi GPS aplikasi LogiTrack Mobile.';
    }

    protected function getHeaderWidgets(): array
    {
        return [MonitoringStats::class];
    }
}