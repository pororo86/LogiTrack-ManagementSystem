<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ShipmentResource;
use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\FleetMapWidget;
use App\Filament\Widgets\LatestShipments;
use App\Filament\Widgets\QuickInfo;
use App\Models\User;
use App\Support\Period;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Dashboard Monitoring';

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can('dashboard.view');
    }

    public function getSubheading(): ?string
    {
        return 'Pantau seluruh proses pengiriman secara real-time';
    }

    public function getColumns(): int
    {
        return 3;
    }

    public function getWidgets(): array
    {
        return [
            DashboardStats::class,
            FleetMapWidget::class,
            LatestShipments::class,
            QuickInfo::class,
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('month')
                ->label('Periode KPI')
                ->options(fn (): array => ShipmentResource::monthOptions())
                ->default(Period::month()->ym)
                ->selectablePlaceholder(false)
                ->live(),
        ]);
    }
}