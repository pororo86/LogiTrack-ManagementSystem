<?php

namespace App\Observers;

use App\Events\ShipmentStatusUpdated;
use App\Models\Shipment;
use App\Support\Realtime;
use Illuminate\Support\Facades\Cache;

class ShipmentObserver
{
    public function updated(Shipment $shipment): void
    {
        if (! $shipment->wasChanged('status')) {
            return;
        }

        Realtime::afterCommit('shipment.status', function () use ($shipment) {
            // Panel yang menyegarkan data harus mendapat keadaan baru, bukan salinan 5 detik lalu.
            Cache::forget('fleet:snapshot');

            event(ShipmentStatusUpdated::fromShipment($shipment));
        });
    }
}