<?php

namespace App\Models;

use App\Enums\DestinationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentDestination extends Model
{
    protected $fillable = [
        'shipment_id', 'company_id', 'sequence', 'company_name', 'address', 'city',
        'latitude', 'longitude', 'validation_radius', 'status', 'arrival_time', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'status' => DestinationStatus::class,
            'arrival_time' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}