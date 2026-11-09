<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Exceptions\ShipmentRuleException;

class ShipmentStatusMachine
{
    /** Dari status => status tujuan yang diizinkan. */
    private const MAP = [
        'draft' => ['assigned'],
        'assigned' => ['ready_for_loading'],
        'ready_for_loading' => ['loading'],
        'loading' => ['loaded'],
        'loaded' => ['in_transit'],
        'in_transit' => ['arrived'],
        'arrived' => ['unloading'],
        'unloading' => ['unloaded'],
        'unloaded' => ['next_destination', 'warehouse', 'completed'],
        'next_destination' => ['in_transit', 'warehouse'],
        'warehouse' => ['completed'],
    ];

    public function canTransition(ShipmentStatus $from, ShipmentStatus $to): bool
    {
        // Pembatalan (oleh admin) boleh dari status mana pun yang belum final.
        if ($to === ShipmentStatus::Cancelled) {
            return ! $from->isFinal();
        }

        return in_array($to->value, self::MAP[$from->value] ?? [], true);
    }

    public function assertTransition(ShipmentStatus $from, ShipmentStatus $to): void
    {
        if (! $this->canTransition($from, $to)) {
            throw ShipmentRuleException::conflict(
                "Perubahan status dari {$from->getLabel()} ke {$to->getLabel()} tidak diizinkan.",
                'invalid_transition',
                ['current_status' => $from->value, 'requested_status' => $to->value],
            );
        }
    }
}