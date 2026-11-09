<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Policy dasar: setiap aksi memeriksa izin "<modul>.<aksi>" milik Spatie. */
abstract class ModulePolicy
{
    abstract protected function module(): string;

    public function viewAny(User $user): bool
    {
        return $user->can($this->module().'.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can($this->module().'.view');
    }

    public function create(User $user): bool
    {
        return $user->can($this->module().'.create');
    }

    public function update(User $user, Model $record): bool
    {
        return $user->can($this->module().'.update');
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->can($this->module().'.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can($this->module().'.delete');
    }

    public function restore(User $user, Model $record): bool
    {
        return false;
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }
}