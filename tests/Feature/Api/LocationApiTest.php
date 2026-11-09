<?php

namespace Tests\Feature\Api;

use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use App\Services\DriverLocationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LocationApiTest extends TestCase
{
    use RefreshDatabase;

    private const A = [-6.1266, 106.7984];

    private Driver $driver;

    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        config([
            'logitrack.gps.max_accuracy' => 100,
            'logitrack.gps.max_age_seconds' => 900,
            'logitrack.location.min_interval_seconds' => 5,
            'logitrack.location.max_speed_ms' => 55,
            'logitrack.location.stationary_meters' => 5,
            'logitrack.location.stationary_seconds' => 60,
        ]);

        $this->driver = $this->makeDriver('a@t.test', 'DRV-A');
        $this->shipment = $this->makeShipment($this->driver, 'in_transit');
        Sanctum::actingAs($this->driver->user, ['driver']);
    }

    private function makeDriver(string $email, string $code): Driver
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole('driver');

        return Driver::create(['user_id' => $user->id, 'driver_code' => $code]);
    }

    private function makeShipment(Driver $driver, string $status): Shipment
    {
        return Shipment::create([
            'shipment_number' => 'INV-20261108-'.str_pad((string) (Shipment::withTrashed()->count() + 1), 4, '0', STR_PAD_LEFT),
            'driver_id' => $driver->id,
            'status' => $status,
        ]);
    }

    private function ping(float $lat, float $lng, int $secondsAgo = 0, array $extra = [])
    {
        return $this->postJson('/api/driver/location', array_merge([
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy' => 8,
            'recorded_at' => now()->subSeconds($secondsAgo)->toIso8601String(),
        ], $extra));
    }

    public function test_stores_location_and_marks_driver_seen(): void
    {
        $this->ping(...self::A, secondsAgo: 10)
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.stored', true)
            ->assertJsonPath('data.interval_seconds', config('logitrack.location_interval_seconds'))
            ->assertJsonPath('data.location.latitude', -6.1266);

        $this->assertDatabaseHas('driver_locations', [
            'driver_id' => $this->driver->id, 'shipment_id' => $this->shipment->id,
        ]);
        $this->assertNotNull($this->driver->fresh()->last_seen_at);
    }

    public function test_shipment_specific_endpoint_works(): void
    {
        $this->postJson("/api/shipments/{$this->shipment->id}/locations", [
            'latitude' => -6.1266, 'longitude' => 106.7984, 'accuracy' => 8,
            'recorded_at' => now()->subSeconds(5)->toIso8601String(),
        ])->assertCreated()->assertJsonPath('data.stored', true);
    }

    public function test_alias_without_trackable_shipment_is_conflict(): void
    {
        $this->shipment->update(['status' => 'loaded']);

        $this->ping(...self::A)
            ->assertStatus(409)
            ->assertJsonPath('errors.reason', 'tracking_not_active');
    }

    public function test_status_not_trackable_is_conflict_on_shipment_endpoint(): void
    {
        $this->shipment->update(['status' => 'assigned']);

        $this->postJson("/api/shipments/{$this->shipment->id}/locations", [
            'latitude' => -6.1266, 'longitude' => 106.7984, 'accuracy' => 8,
            'recorded_at' => now()->toIso8601String(),
        ])->assertStatus(409)->assertJsonPath('errors.reason', 'tracking_not_active');

        $this->assertDatabaseCount('driver_locations', 0);
    }

    public function test_other_drivers_shipment_is_forbidden(): void
    {
        $other = $this->makeDriver('b@t.test', 'DRV-B');
        $theirs = $this->makeShipment($other, 'in_transit');

        $this->postJson("/api/shipments/{$theirs->id}/locations", [
            'latitude' => -6.1266, 'longitude' => 106.7984, 'accuracy' => 8,
            'recorded_at' => now()->toIso8601String(),
        ])->assertForbidden();

        $this->assertDatabaseCount('driver_locations', 0);
    }

    public function test_poor_accuracy_is_ignored_but_driver_is_still_seen(): void
    {
        $this->ping(...self::A, extra: ['accuracy' => 150])
            ->assertOk()
            ->assertJsonPath('data.stored', false)
            ->assertJsonPath('data.reason', 'accuracy_poor');

        $this->assertDatabaseCount('driver_locations', 0);
        $this->assertNotNull($this->driver->fresh()->last_seen_at);
    }

    public function test_future_timestamp_is_rejected(): void
    {
        $this->ping(...self::A, secondsAgo: -300)
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'timestamp_future');
    }

    public function test_too_old_is_ignored(): void
    {
        $this->ping(...self::A, secondsAgo: 1200)
            ->assertOk()
            ->assertJsonPath('data.reason', 'too_old');
    }

    public function test_too_frequent_and_out_of_order_are_ignored(): void
    {
        $this->ping(...self::A, secondsAgo: 30)->assertCreated();

        $this->ping(...self::A, secondsAgo: 28)->assertJsonPath('data.reason', 'too_frequent');
        $this->ping(...self::A, secondsAgo: 40)->assertJsonPath('data.reason', 'out_of_order');

        $this->assertDatabaseCount('driver_locations', 1);
    }

    public function test_stationary_is_ignored_until_driver_moves(): void
    {
        $this->ping(...self::A, secondsAgo: 60)->assertCreated();
        $this->ping(...self::A, secondsAgo: 40)->assertJsonPath('data.reason', 'stationary');

        // Sekitar 50 m ke utara
        $this->ping(self::A[0] + 0.00045, self::A[1], 20)->assertCreated();

        $this->assertDatabaseCount('driver_locations', 2);
    }

    public function test_implausible_jump_is_ignored(): void
    {
        $this->ping(...self::A, secondsAgo: 30)->assertCreated();

        // Sekitar 20 km dalam 10 detik
        $this->ping(self::A[0] + 0.18, self::A[1], 20)
            ->assertOk()
            ->assertJsonPath('data.stored', false)
            ->assertJsonPath('data.reason', 'implausible_jump');
    }

    public function test_negative_speed_and_heading_become_null(): void
    {
        $this->ping(...self::A, secondsAgo: 10, extra: ['speed' => -1, 'heading' => -1])
            ->assertCreated();

        $this->assertDatabaseHas('driver_locations', ['speed' => null, 'heading' => null]);
    }

    public function test_validation_errors(): void
    {
        $this->postJson('/api/driver/location', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude', 'longitude', 'accuracy', 'recorded_at']);

        $this->ping(200, 106.8)->assertStatus(422)->assertJsonValidationErrors('latitude');
    }

    public function test_history_is_ordered_and_pageable(): void
    {
        foreach ([60, 40, 20] as $i => $ago) {
            $this->ping(self::A[0] + 0.0005 * $i, self::A[1], $ago)->assertCreated();
        }

        $res = $this->getJson("/api/shipments/{$this->shipment->id}/locations")
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.has_more', false);

        $firstId = $res->json('data.items.0.id');

        $this->getJson("/api/shipments/{$this->shipment->id}/locations?after_id={$firstId}")
            ->assertJsonCount(2, 'data.items');

        $this->getJson("/api/shipments/{$this->shipment->id}/locations?limit=1")
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.has_more', true);
    }

    public function test_history_of_other_drivers_shipment_is_forbidden(): void
    {
        $other = $this->makeDriver('b@t.test', 'DRV-B');
        $theirs = $this->makeShipment($other, 'in_transit');

        $this->getJson("/api/shipments/{$theirs->id}/locations")->assertForbidden();
    }

    public function test_latest_position_comes_from_cache_with_database_fallback(): void
    {
        $this->ping(...self::A, secondsAgo: 10)->assertCreated();

        $service = app(DriverLocationService::class);
        $this->assertEqualsWithDelta(-6.1266, $service->latestFor($this->driver)['latitude'], 0.00001);

        Cache::flush();
        $this->assertEqualsWithDelta(106.7984, $service->latestFor($this->driver)['longitude'], 0.00001);
    }

    public function test_driver_stale_flag(): void
    {
        $driver = $this->driver->fresh();
        $this->assertTrue($driver->is_stale);

        $driver->update(['last_seen_at' => now()]);
        $this->assertFalse($driver->fresh()->is_stale);

        $driver->update(['last_seen_at' => now()->subMinutes(5)]);
        $this->assertTrue($driver->fresh()->is_stale);
    }
}