<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DestinationStatus: string implements HasLabel, HasColor
{
    case Pending = 'pending';
    case Arrived = 'arrived';
    case Unloading = 'unloading';
    case Completed = 'completed';
    case Skipped = 'skipped';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu',
            self::Arrived => 'Tiba',
            self::Unloading => 'Membongkar',
            self::Completed => 'Selesai',
            self::Skipped => 'Dilewati',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Skipped => 'danger',
            self::Pending => 'gray',
            default => 'primary',
        };
    }
}