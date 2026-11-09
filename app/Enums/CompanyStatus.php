<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CompanyStatus: string implements HasLabel, HasColor
{
    case Active = 'active';
    case NeedsVerification = 'needs_verification';
    case Inactive = 'inactive';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::NeedsVerification => 'Perlu Verifikasi',
            self::Inactive => 'Nonaktif',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::NeedsVerification => 'warning',
            self::Inactive => 'gray',
        };
    }
}