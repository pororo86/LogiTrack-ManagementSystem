<?php

namespace App\Events;

use App\Models\Shipment;

class ShipmentStatusUpdated extends RealtimeEvent
{
    public static function fromShipment(Shipment $s): self
    {
        return new self([
            'shipment_id' => $s->id,
            'shipment_number' => $s->shipment_number,
            'driver_id' => $s->driver_id,
            'status' => $s->status->value,
            'status_label' => $s->status->getLabel(),
            'display_status' => $s->display_status,
            'occurred_at' => now()->toIso8601String(),
        ]);
    }

    public function broadcastAs(): string
    {
        return 'shipment.status';
    }
}