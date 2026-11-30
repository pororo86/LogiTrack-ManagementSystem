<?php

namespace Tests\Feature\Security;

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnvPlaceholderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_security_check_fails_in_production_when_example_values_are_left_in(): void
    {
        $connection = (string) config('database.default');
        $this->app['env'] = 'production';
        config([
            "database.connections.{$connection}.password" => 'ISI_PASSWORD_KUAT',
            'database.redis.default.password' => 'ISI_PASSWORD_REDIS',
            'app.url' => 'https://logitrack.contoh.com',
        ]);

        $this->artisan('logitrack:security-check')
            ->expectsOutputToContain('masih berisi nilai contoh')
            ->assertExitCode(1);
    }

    public function test_outside_production_it_only_warns(): void
    {
        $connection = (string) config('database.default');
        config([
            "database.connections.{$connection}.password" => 'ISI_PASSWORD_KUAT',
            'database.redis.default.host' => '127.0.0.1',
            'cors.allowed_origins' => [],
        ]);

        $this->artisan('logitrack:security-check')
            ->expectsOutputToContain('masih berisi nilai contoh')
            ->assertExitCode(0);
    }

    public function test_real_values_are_not_flagged(): void
    {
        $connection = (string) config('database.default');
        $this->app['env'] = 'production';
        config([
            "database.connections.{$connection}.password" => 'kata-sandi-db-yang-kuat',
            'database.redis.default.password' => 'kata-sandi-redis',
            'app.url' => 'https://logitrack.example.com',
        ]);

        $this->artisan('logitrack:security-check')
            ->doesntExpectOutputToContain('masih berisi nilai contoh')
            ->assertExitCode(1);   // tetap gagal karena pemeriksaan lain; yang diuji hanya pemeriksaan nilai contoh
    }
}