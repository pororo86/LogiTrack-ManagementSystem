<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'type', 'address', 'city', 'latitude', 'longitude',
        'validation_radius', 'receiver_name', 'status',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'status' => CompanyStatus::class,
        ];
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

        /** Dipakai sebagai warehouse oleh pengiriman yang belum selesai. */
    public function isInUse(): bool
    {
        return Shipment::where('warehouse_id', $this->id)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->exists();
    }
}