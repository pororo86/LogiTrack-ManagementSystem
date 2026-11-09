<?php

namespace App\Policies;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\User;

class ShipmentPolicy
{
    /**
     * Admin/staff (izin "shipments.view" dari matriks Role & Akses) boleh melihat semua pengiriman.
     * Driver hanya boleh melihat pengiriman miliknya.
     */
    public function view(User $user, Shipment $shipment): bool
    {
        return $user->can('shipments.view') || $this->owns($user, $shipment);
    }

    /** Diubah lewat API hanya oleh pemilik, dan hanya sebelum proses muat dimulai. */
    public function update(User $user, Shipment $shipment): bool
    {
        return $this->owns($user, $shipment)
            && in_array($shipment->status, [ShipmentStatus::Draft, ShipmentStatus::Assigned], true);
    }

    /** Menjalankan tahap pengiriman (validasi, start, complete): hanya driver pemilik. */
    public function operate(User $user, Shipment $shipment): bool
    {
        return $this->owns($user, $shipment);
    }

    private function owns(User $user, Shipment $shipment): bool
    {
        return $user->driver !== null && $shipment->driver_id === $user->driver->id;
    }
}