<?php

namespace App\Models;

use App\Enums\VehicleStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'vehicle_code', 'plate_number', 'type', 'brand', 'model', 'capacity_kg', 'status',
    ];

    protected function casts(): array
    {
        return ['status' => VehicleStatus::class];
    }

    public function driver(): HasOne
    {
        return $this->hasOne(Driver::class);
    }

    /** "Mitsubishi Canter" (merek + model). */
    public function getNameAttribute(): string
    {
        $name = trim(($this->brand ?? '').' '.($this->model ?? ''));

        return $name !== '' ? $name : $this->type;
    }

    /** 5000 -> "5 Ton", 7500 -> "7,5 Ton", 800 -> "800 kg". */
    public function getCapacityLabelAttribute(): ?string
    {
        $kg = $this->capacity_kg;

        if ($kg === null) {
            return null;
        }
        if ($kg < 1000) {
            return $kg.' kg';
        }

        return rtrim(rtrim(number_format($kg / 1000, 1, ',', ''), '0'), ',').' Ton';
    }

        /** Dipakai driver sebagai kendaraan bawaan, atau oleh pengiriman yang belum selesai. */
    public function isInUse(): bool
    {
        return Driver::where('vehicle_id', $this->id)->exists()
            || Shipment::where('vehicle_id', $this->id)
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->exists();
    }
}