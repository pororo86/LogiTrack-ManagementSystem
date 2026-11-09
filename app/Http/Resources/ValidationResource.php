<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ValidationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shipment_id' => $this->shipment_id,
            'destination_id' => $this->destination_id,
            'validation_type' => $this->validation_type->value,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy' => $this->accuracy,
            'distance_from_destination' => $this->distance_from_destination,
            'validation_radius' => $this->validation_radius,
            'gps_valid' => $this->gps_valid,
            'captured_at' => $this->captured_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'status_before' => $this->status_before,
            'status_after' => $this->status_after,
            'photo' => $this->whenLoaded('photos', function () {
                $p = $this->photos->first();

                return $p ? [
                    'mime_type' => $p->mime_type,
                    'file_size' => $p->file_size,
                    'width' => $p->width,
                    'height' => $p->height,
                ] : null;
            }),
        ];
    }
}