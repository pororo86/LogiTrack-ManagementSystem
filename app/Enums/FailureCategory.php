<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FailureCategory: string implements HasLabel
{
    case InvalidAddress = 'invalid_address';
    case ReceiverAbsent = 'receiver_absent';
    case Operational = 'operational';

    public function getLabel(): string
    {
        return match ($this) {
            self::InvalidAddress => 'Alamat tidak valid',
            self::ReceiverAbsent => 'Penerima tidak ada',
            self::Operational => 'Kendala operasional',
        };
    }
}