<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LocationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shipment_id' => $this->shipment_id,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            'speed' => $this->speed,                                   // m/s
            'speed_kmh' => $this->speed !== null ? round($this->speed * 3.6, 1) : null,
            'heading' => $this->heading,
            'recorded_at' => $this->recorded_at?->toIso8601String(),
        ];
    }
}