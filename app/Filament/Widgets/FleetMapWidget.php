<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class FleetMapWidget extends Widget
{
    protected string $view = 'filament.widgets.fleet-map';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;
    protected static bool $isLazy = false;
}