<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum VehicleStatus: string implements HasLabel, HasColor
{
    case Ready = 'ready';
    case OnDuty = 'on_duty';
    case Waiting = 'waiting';
    case Maintenance = 'maintenance';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ready => 'Siap',
            self::OnDuty => 'Bertugas',
            self::Waiting => 'Menunggu',
            self::Maintenance => 'Perawatan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ready => 'success',
            self::OnDuty => 'primary',
            self::Waiting => 'warning',
            self::Maintenance => 'danger',
        };
    }
}