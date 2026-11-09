<?php

namespace App\Services;

use App\Models\Shipment;

class ShipmentNumberGenerator
{
    public function next(): string
    {
        $prefix = config('logitrack.shipment_prefix', 'INV');
        $date = now('Asia/Jakarta')->format('Ymd');

        $last = Shipment::withTrashed()
            ->where('shipment_number', 'like', "{$prefix}-{$date}-%")
            ->max('shipment_number');

        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('%s-%s-%04d', $prefix, $date, $seq);
    }
}