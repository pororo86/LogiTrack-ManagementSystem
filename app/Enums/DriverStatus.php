<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DriverStatus: string implements HasLabel, HasColor
{
    case Available = 'available';
    case OnDelivery = 'on_delivery';
    case Offline = 'offline';
    case Inactive = 'inactive';

    public function getLabel(): string
    {
        return match ($this) {
            self::Available => 'Tersedia',
            self::OnDelivery => 'Dalam Pengiriman',
            self::Offline => 'Offline',
            self::Inactive => 'Nonaktif',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::OnDelivery => 'primary',
            self::Offline => 'gray',
            self::Inactive => 'danger',
        };
    }
}