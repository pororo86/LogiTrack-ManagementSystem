<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ShipmentStatus: string implements HasLabel, HasColor
{
    case Draft = 'draft';
    case Assigned = 'assigned';
    case ReadyForLoading = 'ready_for_loading';
    case Loading = 'loading';
    case Loaded = 'loaded';
    case InTransit = 'in_transit';
    case Arrived = 'arrived';
    case Unloading = 'unloading';
    case Unloaded = 'unloaded';
    case NextDestination = 'next_destination';
    case Warehouse = 'warehouse';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Menunggu Mobile',
            self::Assigned => 'Ditugaskan',
            self::ReadyForLoading => 'Siap Muat',
            self::Loading => 'Memuat',
            self::Loaded => 'Selesai Muat',
            self::InTransit => 'Dalam Perjalanan',
            self::Arrived => 'Tiba',
            self::Unloading => 'Membongkar',
            self::Unloaded => 'Selesai Bongkar',
            self::NextDestination => 'Tujuan Berikutnya',
            self::Warehouse => 'Ke Warehouse',
            self::Completed => 'Terkirim',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Cancelled => 'danger',
            self::Draft => 'gray',
            self::Assigned, self::ReadyForLoading => 'warning',
            default => 'primary',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }
}