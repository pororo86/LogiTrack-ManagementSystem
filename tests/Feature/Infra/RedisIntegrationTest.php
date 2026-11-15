<?php

namespace Tests\Feature\Infra;

use App\Models\Driver;
use App\Services\DriverLocationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;
use Throwable;

class RedisIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::connection('cache')->ping();
        } catch (Throwable) {
            $this->markTestSkipped('Redis tidak tersedia; test dilewati.');
        }
    }

    public function test_cache_roundtrip_on_redis(): void
    {
        $store = Cache::store('redis');
        $key = 'itest:roundtrip:'.uniqid();

        $store->put($key, ['a' => 1, 'b' => 'x'], 30);
        $this->assertSame(['a' => 1, 'b' => 'x'], $store->get($key));

        $store->forget($key);
        $this->assertNull($store->get($key));
    }

    public function test_add_is_atomic_and_increment_works(): void
    {
        $store = Cache::store('redis');
        $key = 'itest:add:'.uniqid();
        $counter = 'itest:counter:'.uniqid();

        $this->assertTrue($store->add($key, 'first', 30));
        $this->assertFalse($store->add($key, 'second', 30));
        $this->assertSame('first', $store->get($key));

        $store->put($counter, 0, 30);
        $this->assertSame(1, $store->increment($counter));
        $this->assertSame(3, $store->increment($counter, 2));

        $store->forget($key);
        $store->forget($counter);
    }

    public function test_entries_expire_after_their_ttl(): void
    {
        $store = Cache::store('redis');
        $key = 'itest:ttl:'.uniqid();

        $store->put($key, 'sementara', 1);
        $this->assertSame('sementara', $store->get($key));

        usleep(1_600_000);

        $this->assertNull($store->get($key));
    }

    public function test_locks_exclude_each_other(): void
    {
        $name = 'itest:lock:'.uniqid();

        $first = Cache::store('redis')->lock($name, 5);
        $second = Cache::store('redis')->lock($name, 5);

        $this->assertTrue($first->get());
        $this->assertFalse($second->get());

        $first->release();

        $this->assertTrue($second->get());
        $second->release();
    }

    public function test_driver_latest_position_is_served_from_the_redis_store(): void
    {
        $driver = new Driver;
        $driver->id = 987654;
        $key = DriverLocationService::cacheKey($driver->id);

        Cache::store('redis')->put($key, [
            'driver_id' => 987654, 'shipment_id' => 1,
            'latitude' => -6.1266, 'longitude' => 106.7984,
            'accuracy' => 8.0, 'speed' => 10.0, 'heading' => 90.0,
            'recorded_at' => now()->toIso8601String(),
        ], 60);

        config(['cache.default' => 'redis']); // layanan membaca lewat cache bawaan

        $position = app(DriverLocationService::class)->latestFor($driver);

        $this->assertEqualsWithDelta(-6.1266, $position['latitude'], 0.00001);

        Cache::store('redis')->forget($key);
    }

    public function test_redis_check_command_reports_a_working_connection(): void
    {
        $this->artisan('logitrack:redis-check')
            ->expectsOutputToContain('Terhubung')
            ->assertExitCode(0);
    }
}