<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class UserService
{
    public const ROLES = ['admin' => 'Admin', 'staff' => 'Staff', 'driver' => 'Driver'];

    public function create(User $actor, array $data): User
    {
        $user = DB::transaction(function () use ($actor, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'phone' => $data['phone'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);
            $user->assignRole($data['role']);

            if ($data['role'] === 'driver') {
                Driver::create([
                    'user_id' => $user->id,
                    'driver_code' => filled($data['driver_code'] ?? null) ? $data['driver_code'] : $this->nextDriverCode(),
                    'phone' => $data['phone'] ?? null,
                    'company_name' => $data['company_name'] ?? null,
                    'vehicle_id' => $data['vehicle_id'] ?? null,
                ]);
            }

            $this->audit($actor, 'user.created', $user, null, Arr::only($data, ['name', 'email', 'role']));

            return $user;
        });

        Log::info('user.created', ['user_id' => $user->id, 'role' => $data['role'], 'by' => $actor->id]);

        return $user->load('driver');
    }

    public function update(User $actor, User $user, array $data): User
    {
        DB::transaction(function () use ($actor, $user, $data) {
            $oldRole = $this->roleOf($user);
            $old = [
                'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                'is_active' => $user->is_active, 'role' => $oldRole,
            ];

            if (isset($data['role']) && $data['role'] !== $oldRole) {
                $this->changeRole($actor, $user, $oldRole, $data['role']);
            }

            $becomesInactive = array_key_exists('is_active', $data)
                && (bool) $data['is_active'] === false
                && $user->is_active;
            if ($becomesInactive) {
                $this->assertCanDeactivate($actor, $user);
            }

            $fields = Arr::only($data, ['name', 'email', 'phone', 'is_active']);
            if (filled($data['password'] ?? null)) {
                $fields['password'] = $data['password'];
            }
            $user->update($fields);

            if ($user->driver) {
                $driverFields = Arr::only($data, ['company_name', 'vehicle_id']);
                if (filled($data['driver_code'] ?? null)) {
                    $driverFields['driver_code'] = $data['driver_code'];
                }
                if (array_key_exists('phone', $data)) {
                    $driverFields['phone'] = $data['phone'];
                }
                $user->driver->update($driverFields);
            }

            // Akun dinonaktifkan atau password diganti: semua token aplikasi dicabut.
            if ($becomesInactive || isset($fields['password'])) {
                $user->tokens()->delete();
            }

            $this->audit($actor, 'user.updated', $user, $old, Arr::only($data, ['name', 'email', 'phone', 'is_active', 'role'])
                + (isset($fields['password']) ? ['password_changed' => true] : []));
        });

        return $user->refresh()->load('driver');
    }

    public function setActive(User $actor, User $user, bool $active): User
    {
        return $this->update($actor, $user, ['is_active' => $active]);
    }

    public function resetPassword(User $actor, User $user, string $password): void
    {
        DB::transaction(function () use ($actor, $user, $password) {
            $user->update(['password' => $password]);
            $user->tokens()->delete();

            $this->audit($actor, 'user.password_reset', $user, null, ['password_changed' => true]);
        });

        Log::info('user.password_reset', ['user_id' => $user->id, 'by' => $actor->id]);
    }

    // ------------------------------------------------------------ aturan

    private function changeRole(User $actor, User $user, ?string $from, string $to): void
    {
        if ($user->is($actor)) {
            $this->fail('role', 'Anda tidak dapat mengubah peran akun sendiri.');
        }
        if ($from === 'driver' || $to === 'driver') {
            $this->fail('role', 'Peran driver tidak dapat diubah. Buat akun baru bila diperlukan.');
        }
        if ($from === 'admin' && ! $this->otherActiveAdminExists($user)) {
            $this->fail('role', 'Minimal satu admin aktif harus tersisa.');
        }

        $user->syncRoles([$to]);
    }

    private function assertCanDeactivate(User $actor, User $user): void
    {
        if ($user->is($actor)) {
            $this->fail('is_active', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }
        if ($user->hasRole('admin') && ! $this->otherActiveAdminExists($user)) {
            $this->fail('is_active', 'Minimal satu admin aktif harus tersisa.');
        }
    }

    private function otherActiveAdminExists(User $except): bool
    {
        return User::role('admin')->where('is_active', true)->where('id', '!=', $except->id)->exists();
    }

    private function roleOf(User $user): ?string
    {
        return $user->getRoleNames()->first();
    }

    private function nextDriverCode(): string
    {
        $max = Driver::withTrashed()
            ->where('driver_code', 'like', 'DRV-%')
            ->pluck('driver_code')
            ->map(fn ($code) => (int) substr($code, 4))
            ->max() ?? 0;

        return sprintf('DRV-%03d', $max + 1);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    private function audit(User $actor, string $action, User $target, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'auditable_type' => User::class,
            'auditable_id' => $target->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()->ip(),
        ]);
    }
}