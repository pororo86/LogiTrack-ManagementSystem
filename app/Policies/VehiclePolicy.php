<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;

class VehiclePolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'vehicles';
    }

    /** Kendaraan yang sedang dipakai tidak boleh dihapus. */
    public function delete(User $user, Model $record): bool
    {
        /** @var Vehicle $record */
        return parent::delete($user, $record) && ! $record->isInUse();
    }
}