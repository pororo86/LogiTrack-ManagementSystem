<?php

namespace Tests\Feature\Api;

use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Models\ShipmentDestination;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentRouteApiTest extends TestCase
{
    use RefreshDatabase;

    private Driver $driver;

    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Cache::flush();
        config([
            'services.openrouteservice.key' => 'test-key',
            'services.openrouteservice.base_url' => 'https://ors.test',
            'services.openrouteservice.cache_seconds' => 60,
        ]);

        $this->driver = $this->makeDriver('a@t.test', 'DRV-A');
        $this->shipment = Shipment::create([
            'shipment_number' => 'INV-20261220-0001',
            'driver_id' => $this->driver->id,
            'status' => 'in_transit',
        ]);

        ShipmentDestination::create([
            'shipment_id' => $this->shipment->id,
            'sequence' => 1,
            'company_name' => 'PT Tujuan',
            'address' => 'Jl. Contoh 1',
            'city' => 'Jakarta',
            'latitude' => -6.2000,
            'longitude' => 106.8200,
            'validation_radius' => 150,
            'status' => 'pending',
        ]);

        DriverLocation::create([
            'driver_id' => $this->driver->id,
            'shipment_id' => $this->shipment->id,
            'latitude' => -6.1266,
            'longitude' => 106.7984,
            'accuracy' => 8,
            'recorded_at' => now(),
        ]);

        Sanctum::actingAs($this->driver->user, ['driver']);
    }

    private function makeDriver(string $email, string $code): Driver
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole('driver');

        return Driver::create(['user_id' => $user->id, 'driver_code' => $code]);
    }

    private function fakeOrs(): void
    {
        $feature = fn (float $dist, float $dur, array $coords) => [
            'type' => 'Feature',
            'properties' => ['summary' => ['distance' => $dist, 'duration' => $dur]],
            'geometry' => ['type' => 'LineString', 'coordinates' => $coords],
        ];

        Http::fake([
            'ors.test/*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    $feature(9000, 1500, [[106.80, -6.13], [106.81, -6.15], [106.82, -6.20]]),
                    $feature(8000, 900, [[106.80, -6.13], [106.82, -6.20]]),
                ],
            ]),
        ]);
    }

    public function test_returns_road_routes_fastest_first_as_lat_lng(): void
    {
        $this->fakeOrs();

        $this->getJson("/api/shipments/{$this->shipment->id}/route")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.routes')
            ->assertJsonPath('data.routes.0.recommended', true)
            ->assertJsonPath('data.routes.0.duration_s', 900)
            ->assertJsonPath('data.routes.0.points.0', [-6.13, 106.8])
            ->assertJsonPath('data.routes.1.recommended', false);

        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'test-key')
            && $r['coordinates'][0] === [106.7984, -6.1266]);
    }

    public function test_explicit_target_coordinates_are_used(): void
    {
        $this->fakeOrs();
        ShipmentDestination::query()->delete();

        $this->getJson("/api/shipments/{$this->shipment->id}/route?to_lat=-6.25&to_lng=106.9")
            ->assertOk()
            ->assertJsonPath('data.destination_id', null)
            ->assertJsonPath('data.to.latitude', -6.25);

        Http::assertSent(fn ($r) => $r['coordinates'][1] === [106.9, -6.25]);
    }

    public function test_second_identical_request_uses_cache(): void
    {
        $this->fakeOrs();

        $this->getJson("/api/shipments/{$this->shipment->id}/route")->assertOk();
        $this->getJson("/api/shipments/{$this->shipment->id}/route")->assertOk();

        Http::assertSentCount(1);
    }

    public function test_missing_api_key_is_503(): void
    {
        config(['services.openrouteservice.key' => null]);

        $this->getJson("/api/shipments/{$this->shipment->id}/route")
            ->assertStatus(503)
            ->assertJsonPath('errors.reason', 'route_unavailable');
    }

    public function test_provider_error_is_503(): void
    {
        Http::fake(['ors.test/*' => Http::response([], 500)]);

        $this->getJson("/api/shipments/{$this->shipment->id}/route")
            ->assertStatus(503);
    }

    public function test_without_driver_position_is_conflict(): void
    {
        DriverLocation::query()->delete();

        $this->getJson("/api/shipments/{$this->shipment->id}/route")
            ->assertStatus(409)
            ->assertJsonPath('errors.reason', 'no_driver_position');
    }

    public function test_other_drivers_shipment_is_forbidden(): void
    {
        $other = $this->makeDriver('b@t.test', 'DRV-B');
        $theirs = Shipment::create([
            'shipment_number' => 'INV-20261220-0002',
            'driver_id' => $other->id,
            'status' => 'in_transit',
        ]);

        $this->getJson("/api/shipments/{$theirs->id}/route")->assertForbidden();
    }
}
