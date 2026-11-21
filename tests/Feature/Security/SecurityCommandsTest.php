<?php

namespace Tests\Feature\Security;

use App\Console\Commands\MakeAdmin;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SecurityCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    // ------------------------------------------------------------ logitrack:make-admin

    private function makeAdmin(string $email, string $password, string $confirm, array $options = [])
    {
        return $this->artisan('logitrack:make-admin', ['email' => $email] + $options)
            ->expectsQuestion(MakeAdmin::PROMPT_PASSWORD, $password)
            ->expectsQuestion(MakeAdmin::PROMPT_CONFIRM, $confirm);
    }

    public function test_make_admin_creates_an_active_admin_with_a_hashed_password(): void
    {
        $this->makeAdmin('Baru@Perusahaan.id', 'KataSandi123', 'KataSandi123', ['--name' => 'Admin Baru'])
            ->expectsOutputToContain('dibuat')
            ->assertExitCode(0);

        $user = User::where('email', 'baru@perusahaan.id')->firstOrFail();

        $this->assertSame('Admin Baru', $user->name);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->hasRole('admin'));
        $this->assertTrue(Hash::check('KataSandi123', $user->password));
        $this->assertNotSame('KataSandi123', $user->password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created_by_cli', 'auditable_id' => $user->id]);
    }

    public function test_make_admin_rejects_a_weak_password(): void
    {
        $this->makeAdmin('lemah@perusahaan.id', 'pendek1', 'pendek1')->assertExitCode(1);

        $this->assertNull(User::where('email', 'lemah@perusahaan.id')->first());
    }

    public function test_make_admin_rejects_a_password_without_digits(): void
    {
        $this->makeAdmin('huruf@perusahaan.id', 'hanyahurufsaja', 'hanyahurufsaja')->assertExitCode(1);

        $this->assertNull(User::where('email', 'huruf@perusahaan.id')->first());
    }

    public function test_make_admin_rejects_mismatched_confirmation(): void
    {
        $this->makeAdmin('beda@perusahaan.id', 'KataSandi123', 'KataSandi124')
            ->expectsOutputToContain('tidak sama')
            ->assertExitCode(1);

        $this->assertNull(User::where('email', 'beda@perusahaan.id')->first());
    }

    public function test_make_admin_rejects_an_existing_email_before_asking_for_a_password(): void
    {
        User::factory()->create(['email' => 'ada@perusahaan.id']);

        $this->artisan('logitrack:make-admin', ['email' => 'ada@perusahaan.id'])->assertExitCode(1);
    }

    public function test_make_admin_explains_when_the_admin_role_is_missing(): void
    {
        Role::where('name', 'admin')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->artisan('logitrack:make-admin', ['email' => 'baru@perusahaan.id'])
            ->expectsOutputToContain('belum ada')
            ->assertExitCode(1);
    }

    // ------------------------------------------------------------ logitrack:security-check

    /** Pengaturan production yang sehat. */
    private function hardenedProduction(): void
    {
        $connection = (string) config('database.default');

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'app.debug' => false,
            'app.url' => 'https://logitrack.example.com',
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'logitrack.security.hsts' => true,
            'logitrack.security.csp' => 'report-only',
            'logitrack.realtime.scheme' => 'https',
            'cors.allowed_origins' => ['https://logitrack.example.com'],
            'cors.allowed_origins_patterns' => [],
            'cors.supports_credentials' => false,
            'reverb.apps.apps.0.allowed_origins' => ['logitrack.example.com'],
            "database.connections.{$connection}.password" => 'kata-sandi-db-yang-kuat',
            "database.connections.{$connection}.username" => 'logitrack_app',
            'database.redis.default.password' => 'kata-sandi-redis',
            'broadcasting.connections.reverb.secret' => str_repeat('s', 32),
            'logitrack.photo.disk' => 'shared',
            'logitrack.report.disk' => 'shared',
            'queue.default' => 'redis',
            'logging.channels.single.level' => 'warning',
        ]);

        $this->app['env'] = 'production';

        User::factory()->create()->assignRole('admin');
    }

    public function test_security_check_fails_for_an_insecure_production_setup(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true]);

        $this->artisan('logitrack:security-check')
            ->expectsOutputToContain('APP_DEBUG')
            ->assertExitCode(1);
    }

    public function test_security_check_passes_for_a_hardened_production_setup(): void
    {
        $this->hardenedProduction();

        $this->artisan('logitrack:security-check')
            ->expectsOutputToContain('0 gagal')
            ->assertExitCode(0);
    }

    public function test_security_check_flags_demo_accounts_with_the_demo_password(): void
    {
        $this->hardenedProduction();
        User::factory()->create(['email' => 'budi@logitrack.test']);   // password bawaan factory: "password"

        $this->artisan('logitrack:security-check')
            ->expectsOutputToContain('budi@logitrack.test')
            ->assertExitCode(1);
    }

    public function test_security_check_only_warns_outside_production(): void
    {
        config([
            'app.debug' => true,
            'database.redis.default.host' => '127.0.0.1',
            'cors.allowed_origins' => [],
        ]);

        $this->artisan('logitrack:security-check')
            ->expectsOutputToContain('PERINGATAN')
            ->assertExitCode(0);
    }

    // ------------------------------------------------------------ seeder

    public function test_database_seeder_only_creates_roles_in_production(): void
    {
        $this->app['env'] = 'production';

        (new DatabaseSeeder)->setContainer($this->app)->run();

        $this->assertSame(0, User::count());
        $this->assertTrue(Role::where('name', 'admin')->exists());
    }

    public function test_demo_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        (new DemoDataSeeder)->setContainer($this->app)->run();

        $this->assertSame(0, User::count());
    }
}