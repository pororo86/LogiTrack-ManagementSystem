<?php

namespace App\Events;

use App\Models\ShipmentValidation;
use Illuminate\Broadcasting\PrivateChannel;

class ValidationSubmitted extends RealtimeEvent
{
    public static function fromValidation(ShipmentValidation $v): self
    {
        return new self([
            'validation_id' => $v->id,
            'shipment_id' => $v->shipment_id,
            'driver_id' => $v->driver_id,
            'type' => $v->validation_type->value,
            'type_label' => $v->validation_type->label(),
            'gps_valid' => $v->gps_valid,
            'distance' => $v->distance_from_destination,
            'received_at' => $v->received_at?->toIso8601String(),
        ]);
    }

    /** Hanya halaman detail pengiriman yang membutuhkannya. */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('shipments')];
    }

    public function broadcastAs(): string
    {
        return 'validation.submitted';
    }
}