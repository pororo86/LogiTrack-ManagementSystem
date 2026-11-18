<?php

namespace App\Broadcasting;

use App\Models\User;

class ShipmentsChannel
{
    public function join(User $user): bool
    {
        return $user->is_active && $user->can('shipments.view');
    }
}