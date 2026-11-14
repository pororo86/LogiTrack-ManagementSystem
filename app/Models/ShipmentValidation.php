<?php

namespace App\Models;

use App\Enums\ValidationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShipmentValidation extends Model
{
    protected $fillable = [
        'shipment_id', 'destination_id', 'driver_id', 'validation_type',
        'latitude', 'longitude', 'accuracy', 'distance_from_destination',
        'validation_radius', 'gps_valid', 'captured_at', 'received_at',
        'status_before', 'status_after', 'remarks', 'client_uuid',
    ];

    protected function casts(): array
    {
        return [
            'validation_type' => ValidationType::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'gps_valid' => 'boolean',
            'captured_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(ShipmentDestination::class, 'destination_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ValidationPhoto::class, 'validation_id');
    }
}