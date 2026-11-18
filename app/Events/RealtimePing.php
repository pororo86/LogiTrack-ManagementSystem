<?php

namespace App\Events;

/** Event percobaan untuk logitrack:realtime-check --ping. */
class RealtimePing extends RealtimeEvent
{
    public function broadcastAs(): string
    {
        return 'realtime.ping';
    }
}