<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Dasar semua event realtime: disiarkan langsung (tanpa antrean) ke saluran privat. */
abstract class RealtimeEvent implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param  array<string, mixed>  $payload */
    public function __construct(public array $payload)
    {
    }

    /** @return PrivateChannel[] */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('fleet'), new PrivateChannel('shipments')];
    }

    abstract public function broadcastAs(): string;

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}