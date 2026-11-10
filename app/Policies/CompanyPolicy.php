<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CompanyPolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'companies';
    }

    /** Warehouse yang dipakai pengiriman aktif tidak boleh dihapus. */
    public function delete(User $user, Model $record): bool
    {
        /** @var Company $record */
        return parent::delete($user, $record) && ! $record->isInUse();
    }
}