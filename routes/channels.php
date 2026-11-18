<?php

use App\Broadcasting\FleetChannel;
use App\Broadcasting\ShipmentsChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn ($user, $id) => (int) $user->id === (int) $id);

// Peta dan monitoring armada: admin/staff aktif yang boleh melihat Monitoring GPS.
Broadcast::channel('fleet', FleetChannel::class);

// Detail pengiriman: admin/staff aktif yang boleh melihat pengiriman.
Broadcast::channel('shipments', ShipmentsChannel::class);