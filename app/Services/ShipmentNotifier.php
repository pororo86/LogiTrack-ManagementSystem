<?php

namespace App\Services;

use App\Jobs\SendShipmentNotification;
use App\Models\Shipment;
use App\Support\Background;

/** Pintu tunggal pemicu notifikasi pengiriman. Mengikuti saklar di halaman Pengaturan. */
class ShipmentNotifier
{
    public static function assigned(Shipment $shipment): void
    {
        self::send('assigned', $shipment);
    }

    public static function arrived(Shipment $shipment, ?string $destination): void
    {
        self::send('arrived', $shipment, ['destination' => $destination]);
    }

    public static function completed(Shipment $shipment): void
    {
        self::send('completed', $shipment);
    }

    private static function send(string $event, Shipment $shipment, array $context = []): void
    {
        if (! AppSettings::get('notify.status_changed', true)) {
            return;
        }

        Background::dispatch(
            "notification.$event",
            fn () => SendShipmentNotification::dispatch($event, $shipment->id, $context)
        );
    }
}