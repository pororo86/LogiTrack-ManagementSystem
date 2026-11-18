<?php

namespace App\Broadcasting;

use App\Models\User;

class FleetChannel
{
    public function join(User $user): bool
    {
        return $user->is_active && $user->can('monitoring.view');
    }
}