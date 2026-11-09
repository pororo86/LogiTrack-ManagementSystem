<?php

namespace App\Policies;

class VehiclePolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'vehicles';
    }
}