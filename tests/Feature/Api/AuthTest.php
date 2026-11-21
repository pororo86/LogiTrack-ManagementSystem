<?php

namespace Tests\Feature\Api;

use App\Models\Driver;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeDriver(array $attrs = []): User
    {
        $user = User::factory()->create($attrs + ['email' => 'driver@test.local']);
        $user->assignRole('driver');
        Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-T01']);

        return $user;
    }

    private function loginPayload(string $password = 'password'): array
    {
        return ['email' => 'driver@test.local', 'password' => $password, 'device_name' => 'phpunit'];
    }

    public function test_driver_can_login_and_receive_token(): void
    {
        $this->makeDriver();

        $this->postJson('/api/login', $this->loginPayload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'email', 'roles', 'driver']]]);
    }

    public function test_wrong_password_returns_422(): void
    {
        $this->makeDriver();

        $this->postJson('/api/login', $this->loginPayload('salah'))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('email');
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_inactive_driver_is_rejected(): void
    {
        $this->makeDriver(['is_active' => false]);

        $this->postJson('/api/login', $this->loginPayload())->assertForbidden();
    }

    public function test_admin_cannot_login_to_driver_api(): void
    {
        $admin = User::factory()->create(['email' => 'driver@test.local']);
        $admin->assignRole('admin');

        $this->postJson('/api/login', $this->loginPayload())->assertForbidden();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_me_returns_user_with_valid_token(): void
    {
        $this->makeDriver();
        $token = $this->postJson('/api/login', $this->loginPayload())->json('data.token');

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'driver@test.local')
            ->assertJsonPath('data.driver.driver_code', 'DRV-T01');
    }

    public function test_logout_revokes_token(): void
    {
        $this->makeDriver();
        $token = $this->postJson('/api/login', $this->loginPayload())->json('data.token');

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Guard menyimpan user dari request sebelumnya; reset supaya token dicek ulang.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }
}