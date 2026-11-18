<?php

namespace App\Events;

use App\Models\DriverLocation;

class DriverLocationUpdated extends RealtimeEvent
{
    public static function fromLocation(DriverLocation $l): self
    {
        return new self([
            'driver_id' => $l->driver_id,
            'shipment_id' => $l->shipment_id,
            'latitude' => $l->latitude,
            'longitude' => $l->longitude,
            'accuracy' => $l->accuracy,
            'speed' => $l->speed,
            'speed_kmh' => $l->speed !== null ? round($l->speed * 3.6, 1) : null,
            'heading' => $l->heading,
            'recorded_at' => $l->recorded_at?->toIso8601String(),
        ]);
    }

    public function broadcastAs(): string
    {
        return 'location.updated';
    }
}