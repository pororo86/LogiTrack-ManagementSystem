<?php

namespace Tests\Feature\Admin;

use App\Models\Driver;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelAccessTest extends TestCase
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

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/companies')->assertRedirect('/admin/login');
    }

    public function test_admin_can_open_master_pages(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        foreach (['/admin', '/admin/companies', '/admin/companies/create', '/admin/vehicles', '/admin/vehicles/create'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_staff_follows_permission_matrix(): void
    {
        $this->actingAs($this->userWithRole('staff'));

        $this->get('/admin/companies')->assertOk();
        $this->get('/admin/companies/create')->assertOk();   // staff boleh menambah perusahaan
        $this->get('/admin/vehicles')->assertOk();
        $this->get('/admin/vehicles/create')->assertForbidden(); // staff tidak boleh menambah kendaraan
    }

    public function test_driver_cannot_enter_panel(): void
    {
        $user = $this->userWithRole('driver');
        Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-T']);

        $this->actingAs($user);

        $this->get('/admin')->assertForbidden();
        $this->get('/admin/companies')->assertForbidden();
    }

    public function test_inactive_staff_cannot_enter_panel(): void
    {
        $this->actingAs($this->userWithRole('staff', ['is_active' => false]));

        $this->get('/admin')->assertForbidden();
    }
}