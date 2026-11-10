<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\PermissionCatalog;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use UnitEnum;

class RolesAccess extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'User';

    protected static ?string $navigationLabel = 'Role & Akses';

    protected static ?string $title = 'Role & Akses';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.roles-access';

    /** Peran yang sedang ditampilkan: admin, staff, atau driver. */
    public string $role = 'staff';

    /** @var array<string, array<string, bool>> modul => aksi => diizinkan */
    public array $matrix = [];

    public static function canAccess(): bool
    {
        return self::can('roles.view');
    }

    public function mount(): void
    {
        $this->loadRole('staff');
    }

    public function getSubheading(): ?string
    {
        return 'Atur hak akses setiap peran pengguna LogiTrack';
    }

    public function selectRole(string $role): void
    {
        if (! in_array($role, ['admin', 'staff', 'driver'], true)) {
            return;
        }

        $this->role = $role;
        $this->loadRole($role);
    }

    /** Hanya Staff yang dapat diubah. Admin dan Driver terkunci. */
    public function isEditable(): bool
    {
        return $this->role === 'staff' && self::can('roles.update');
    }

    public function userCount(string $role): int
    {
        return User::role($role)->count();
    }

    public function save(): void
    {
        abort_unless(self::can('roles.update'), 403);

        if ($this->role !== 'staff') {
            Notification::make()->title('Peran ini terkunci dan tidak dapat diubah.')->warning()->send();

            return;
        }

        // Daftar dibangun dari katalog, bukan dari kunci kiriman browser.
        $granted = [];
        foreach (PermissionCatalog::modules() as $module => $definition) {
            foreach ($definition['actions'] as $action) {
                if (! empty($this->matrix[$module][$action])) {
                    $granted[] = "$module.$action";
                }
            }
        }

        $staff = Role::findByName('staff', 'web');
        $before = $staff->permissions->pluck('name')->sort()->values()->all();
        $staff->syncPermissions($granted);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'role.permissions_updated',
            'auditable_type' => Role::class,
            'auditable_id' => $staff->id,
            'old_values' => ['permissions' => $before],
            'new_values' => ['permissions' => collect($granted)->sort()->values()->all()],
            'ip_address' => request()->ip(),
        ]);

        Notification::make()->title('Hak akses disimpan')->success()->send();
    }

    private function loadRole(string $role): void
    {
        $granted = Role::findByName($role, 'web')->permissions->pluck('name')->all();

        $matrix = [];
        foreach (PermissionCatalog::modules() as $module => $definition) {
            foreach ($definition['actions'] as $action) {
                $matrix[$module][$action] = in_array("$module.$action", $granted, true);
            }
        }

        $this->matrix = $matrix;
    }

    private static function can(string $permission): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user !== null && $user->can($permission);
    }
}