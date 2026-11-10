<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\RolesAccess;
use App\Filament\Pages\Settings;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AppSettings;
use App\Services\UserService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserAccessSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role, array $attrs = []): User
    {
        $user = User::factory()->create($attrs);
        $user->assignRole($role);

        return $user;
    }

    private function service(): UserService
    {
        return app(UserService::class);
    }

    private function driverAccount(User $admin, string $email = 'dimas@t.test'): User
    {
        return $this->service()->create($admin, [
            'name' => 'Dimas', 'email' => $email, 'password' => 'rahasia123', 'role' => 'driver',
        ]);
    }

    /** Kunci kolom yang gagal validasi, atau [] bila tidak ada kesalahan. */
    private function failedFields(callable $fn): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }

        return [];
    }

    // ------------------------------------------------------------ halaman

    public function test_admin_can_open_user_role_and_settings_pages(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        foreach (['/admin/users', '/admin/users/create', '/admin/roles-access', '/admin/settings'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_staff_cannot_open_user_role_and_settings_pages(): void
    {
        $this->actingAs($this->userWithRole('staff'));

        foreach (['/admin/users', '/admin/roles-access', '/admin/settings'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    // ------------------------------------------------------------ akun

    public function test_admin_creates_driver_who_can_log_in_to_the_api(): void
    {
        $admin = $this->userWithRole('admin');

        $first = $this->service()->create($admin, [
            'name' => 'Dimas', 'email' => 'dimas@t.test', 'password' => 'rahasia123',
            'phone' => '0812-2200-3300', 'role' => 'driver', 'company_name' => 'PT Sumber',
        ]);
        $second = $this->driverAccount($admin, 'rizky@t.test');

        $this->assertTrue($first->hasRole('driver'));
        $this->assertSame('DRV-001', $first->driver->driver_code);
        $this->assertSame('PT Sumber', $first->driver->company_name);
        $this->assertSame('DRV-002', $second->driver->driver_code);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created']);

        $this->postJson('/api/login', ['email' => 'dimas@t.test', 'password' => 'rahasia123'])
            ->assertOk()
            ->assertJsonPath('data.user.driver.driver_code', 'DRV-001');
    }

    public function test_staff_account_has_no_driver_profile(): void
    {
        $staff = $this->service()->create($this->userWithRole('admin'), [
            'name' => 'Nanda', 'email' => 'nanda@t.test', 'password' => 'rahasia123', 'role' => 'staff',
        ]);

        $this->assertTrue($staff->hasRole('staff'));
        $this->assertNull($staff->driver);
    }

    public function test_create_form_creates_driver_through_service(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Rizky', 'email' => 'rizky@t.test', 'password' => 'rahasia123',
                'role' => 'driver', 'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'rizky@t.test')->firstOrFail();
        $this->assertTrue($user->hasRole('driver'));
        $this->assertSame('DRV-001', $user->driver->driver_code);
    }

    public function test_cannot_deactivate_yourself_or_the_last_admin(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');

        $this->assertSame(['is_active'], $this->failedFields(fn () => $this->service()->setActive($admin, $admin, false)));
        $this->assertSame(['is_active'], $this->failedFields(fn () => $this->service()->setActive($staff, $admin, false)));
        $this->assertTrue($admin->fresh()->is_active);

        // Dengan admin kedua, admin pertama boleh dinonaktifkan oleh admin kedua.
        $second = $this->userWithRole('admin');
        $this->service()->setActive($second, $admin, false);
        $this->assertFalse($admin->fresh()->is_active);
    }

    public function test_role_change_rules(): void
    {
        $admin = $this->userWithRole('admin');
        $other = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');
        $driver = $this->driverAccount($admin);

        // akun sendiri, driver, dan menjadikan driver: ditolak
        $this->assertSame(['role'], $this->failedFields(fn () => $this->service()->update($admin, $admin, ['role' => 'staff'])));
        $this->assertSame(['role'], $this->failedFields(fn () => $this->service()->update($admin, $driver, ['role' => 'staff'])));
        $this->assertSame(['role'], $this->failedFields(fn () => $this->service()->update($admin, $staff, ['role' => 'driver'])));

        // staff menjadi admin: boleh
        $this->service()->update($admin, $staff, ['role' => 'admin']);
        $this->assertTrue($staff->fresh()->hasRole('admin'));

        // menurunkan admin yang tersisa satu-satunya: ditolak
        $this->service()->update($admin, $other, ['role' => 'staff']);
        $this->service()->update($admin, $staff, ['role' => 'staff']);
        $this->assertSame(['role'], $this->failedFields(fn () => $this->service()->update($staff, $admin, ['role' => 'staff'])));
    }

    public function test_deactivating_driver_revokes_tokens_and_blocks_the_api(): void
    {
        $admin = $this->userWithRole('admin');
        $driver = $this->driverAccount($admin);
        $token = $driver->createToken('hp', ['driver'])->plainTextToken;

        $this->withToken($token)->getJson('/api/shipments')->assertOk();

        $this->service()->setActive($admin, $driver, false);

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/shipments')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => 'dimas@t.test', 'password' => 'rahasia123'])->assertForbidden();
    }

    public function test_inactive_driver_with_a_valid_token_is_still_blocked(): void
    {
        $driver = $this->service()->create($this->userWithRole('admin'), [
            'name' => 'Nonaktif', 'email' => 'off@t.test', 'password' => 'rahasia123',
            'role' => 'driver', 'is_active' => false,
        ]);

        Sanctum::actingAs($driver, ['driver']);

        $this->getJson('/api/shipments')->assertForbidden();
    }

    public function test_password_reset_revokes_tokens_and_new_password_works(): void
    {
        $admin = $this->userWithRole('admin');
        $driver = $this->driverAccount($admin);
        $driver->createToken('hp', ['driver']);

        $this->service()->resetPassword($admin, $driver, 'passwordbaru1');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset']);
        $this->postJson('/api/login', ['email' => 'dimas@t.test', 'password' => 'rahasia123'])->assertStatus(422);
        $this->postJson('/api/login', ['email' => 'dimas@t.test', 'password' => 'passwordbaru1'])->assertOk();
    }

    // ------------------------------------------------------------ role dan akses

    public function test_role_matrix_saves_only_known_permissions_for_staff(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(RolesAccess::class)
            ->assertSet('role', 'staff')
            ->set('matrix.reports.export', false)
            ->set('matrix.bogus.hack', true)
            ->call('save');

        $staff = Role::findByName('staff', 'web');
        $this->assertFalse($staff->hasPermissionTo('reports.export'));
        $this->assertTrue($staff->hasPermissionTo('reports.view'));
        $this->assertFalse(Permission::where('name', 'bogus.hack')->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_updated']);
    }

    public function test_admin_role_is_locked(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(RolesAccess::class)
            ->call('selectRole', 'admin')
            ->set('matrix.users.delete', false)
            ->call('save');

        $this->assertTrue(Role::findByName('admin', 'web')->hasPermissionTo('users.delete'));
    }

    public function test_reseeding_does_not_overwrite_staff_permissions(): void
    {
        Role::findByName('staff', 'web')->revokePermissionTo('reports.export');

        $this->seed(RolePermissionSeeder::class);

        $this->assertFalse(Role::findByName('staff', 'web')->fresh()->hasPermissionTo('reports.export'));
    }

    // ------------------------------------------------------------ pengaturan

    public function test_settings_are_saved_and_validated(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(Settings::class)
            ->set('data.company_name', 'PT Baru')
            ->set('data.company_email', 'info@baru.test')
            ->set('data.notify_late', false)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('PT Baru', AppSettings::get('company.name'));
        $this->assertFalse(AppSettings::get('notify.late'));

        Livewire::test(Settings::class)
            ->set('data.company_email', 'bukan-email')
            ->call('save')
            ->assertHasErrors(['data.company_email']);
    }

    // ------------------------------------------------------------ penjagaan penghapusan

    public function test_vehicle_in_use_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $vehicle = Vehicle::create(['vehicle_code' => 'V1', 'plate_number' => 'B 1 X', 'type' => 'Truk', 'status' => 'ready']);

        $this->assertTrue(Gate::forUser($admin)->allows('delete', $vehicle));

        $driverUser = $this->userWithRole('driver');
        $driver = Driver::create(['user_id' => $driverUser->id, 'driver_code' => 'DRV-T', 'vehicle_id' => $vehicle->id]);
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $vehicle));

        $driver->update(['vehicle_id' => null]);
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $vehicle->fresh()));

        Shipment::create(['shipment_number' => 'INV-20261109-0001', 'vehicle_id' => $vehicle->id, 'status' => 'in_transit']);
        $this->assertFalse(Gate::forUser($admin)->allows('delete', $vehicle->fresh()));
    }

    public function test_warehouse_used_by_active_shipment_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $warehouse = Company::create([
            'name' => 'Warehouse', 'type' => 'warehouse', 'latitude' => -6.3, 'longitude' => 107.1, 'status' => 'active',
        ]);
        $shipment = Shipment::create([
            'shipment_number' => 'INV-20261109-0002', 'warehouse_id' => $warehouse->id, 'status' => 'in_transit',
        ]);

        $this->assertFalse(Gate::forUser($admin)->allows('delete', $warehouse));

        $shipment->update(['status' => 'completed']);
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $warehouse->fresh()));
    }
}