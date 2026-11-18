<?php

namespace Tests\Feature\Realtime;

use App\Broadcasting\FleetChannel;
use App\Broadcasting\ShipmentsChannel;
use App\Events\DriverLocationUpdated;
use App\Events\ShipmentStatusUpdated;
use App\Events\ValidationSubmitted;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Models\User;
use App\Services\FleetService;
use App\Support\Realtime;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class RealtimeBroadcastTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
        config([
            'logitrack.photo.disk' => 'local',
            'logitrack.realtime.enabled' => true,
            'logitrack.gps.max_age_seconds' => 900,
            'logitrack.gps.max_accuracy' => 100,
        ]);
    }

    private function userWithRole(string $role, array $attrs = []): User
    {
        $user = User::factory()->create($attrs);
        $user->assignRole($role);

        return $user;
    }

    /** @return array{0: Driver, 1: Shipment} */
    private function driverWithShipment(string $status): array
    {
        $user = $this->userWithRole('driver');
        $driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-'.$user->id]);
        $shipment = Shipment::create([
            'shipment_number' => 'INV-20261110-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
            'driver_id' => $driver->id,
            'status' => $status,
        ]);

        Sanctum::actingAs($user, ['driver']);

        return [$driver, $shipment];
    }

    // ------------------------------------------------------------ otorisasi saluran

    public function test_fleet_channel_allows_active_admin_and_staff_only(): void
    {
        $channel = new FleetChannel;

        $this->assertTrue($channel->join($this->userWithRole('admin')));
        $this->assertTrue($channel->join($this->userWithRole('staff')));
        $this->assertFalse($channel->join($this->userWithRole('driver')));
        $this->assertFalse($channel->join($this->userWithRole('staff', ['is_active' => false])));
    }

    public function test_shipments_channel_allows_active_admin_and_staff_only(): void
    {
        $channel = new ShipmentsChannel;

        $this->assertTrue($channel->join($this->userWithRole('admin')));
        $this->assertTrue($channel->join($this->userWithRole('staff')));
        $this->assertFalse($channel->join($this->userWithRole('driver')));
        $this->assertFalse($channel->join($this->userWithRole('admin', ['is_active' => false])));
    }

    public function test_broadcasting_auth_route_is_registered(): void
    {
        $registered = collect(Route::getRoutes()->getRoutes())
            ->contains(fn ($route) => $route->uri() === 'broadcasting/auth');

        $this->assertTrue(
            $registered,
            "Rute broadcasting/auth tidak ada. Pastikan 'channels:' ada di withRouting() pada bootstrap/app.php."
        );
    }

    // ------------------------------------------------------------ bentuk event

    public function test_events_are_broadcast_immediately_to_the_expected_private_channels(): void
    {
        $names = fn ($event) => array_map(fn ($channel) => $channel->name, $event->broadcastOn());

        $location = new DriverLocationUpdated(['driver_id' => 1]);
        $status = new ShipmentStatusUpdated(['shipment_id' => 2]);
        $validation = new ValidationSubmitted(['shipment_id' => 3]);

        $this->assertSame(['private-fleet', 'private-shipments'], $names($location));
        $this->assertSame(['private-fleet', 'private-shipments'], $names($status));
        $this->assertSame(['private-shipments'], $names($validation));

        $this->assertSame('location.updated', $location->broadcastAs());
        $this->assertSame('shipment.status', $status->broadcastAs());
        $this->assertSame('validation.submitted', $validation->broadcastAs());
        $this->assertSame(['driver_id' => 1], $location->broadcastWith());

        foreach ([$location, $status, $validation] as $event) {
            $this->assertInstanceOf(ShouldBroadcastNow::class, $event); // tanpa antrean
        }
    }

    // ------------------------------------------------------------ lokasi

    public function test_stored_location_is_broadcast(): void
    {
        Event::fake([DriverLocationUpdated::class]);
        [, $shipment] = $this->driverWithShipment('in_transit');

        $this->postJson('/api/driver/location', [
            'latitude' => -6.1266, 'longitude' => 106.7984, 'accuracy' => 8, 'speed' => 10,
            'recorded_at' => now()->toIso8601String(),
        ])->assertCreated();

        Event::assertDispatched(
            DriverLocationUpdated::class,
            fn ($e) => $e->payload['shipment_id'] === $shipment->id
                && abs($e->payload['latitude'] - (-6.1266)) < 0.00001
                && $e->payload['speed_kmh'] === 36.0
        );
        $this->assertSame(1, DriverLocation::count());
    }

    public function test_ignored_location_is_not_broadcast(): void
    {
        Event::fake([DriverLocationUpdated::class]);
        $this->driverWithShipment('in_transit');

        $this->postJson('/api/driver/location', [
            'latitude' => -6.1266, 'longitude' => 106.7984, 'accuracy' => 150, // akurasi buruk: diabaikan
            'recorded_at' => now()->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.stored', false);

        Event::assertNotDispatched(DriverLocationUpdated::class);
    }

    // ------------------------------------------------------------ status

    public function test_status_change_is_broadcast_and_drops_the_cached_fleet_snapshot(): void
    {
        Event::fake([ShipmentStatusUpdated::class]);
        [, $shipment] = $this->driverWithShipment('assigned');

        Cache::put('fleet:snapshot', ['salinan' => 'lama'], 60);

        $shipment->update(['status' => 'in_transit']);

        Event::assertDispatched(
            ShipmentStatusUpdated::class,
            fn ($e) => $e->payload['shipment_id'] === $shipment->id
                && $e->payload['status'] === 'in_transit'
                && $e->payload['status_label'] === 'Dalam Perjalanan'
        );
        $this->assertFalse(Cache::has('fleet:snapshot'));
    }

    public function test_other_changes_do_not_broadcast_a_status_event(): void
    {
        Event::fake([ShipmentStatusUpdated::class]);
        [, $shipment] = $this->driverWithShipment('assigned');

        $shipment->update(['cargo_type' => 'Elektronik']);

        Event::assertNotDispatched(ShipmentStatusUpdated::class);
    }

    public function test_validation_broadcasts_status_and_validation_events(): void
    {
        Event::fake([ShipmentStatusUpdated::class, ValidationSubmitted::class]);
        Queue::fake();
        [, $shipment] = $this->driverWithShipment('assigned');

        $this->post("/api/shipments/{$shipment->id}/validations", [
            'validation_type' => 'ready_to_ship',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'accuracy' => 8,
            'captured_at' => now()->toIso8601String(),
            'photo' => UploadedFile::fake()->image('p.jpg', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated();

        Event::assertDispatched(
            ShipmentStatusUpdated::class,
            fn ($e) => $e->payload['shipment_id'] === $shipment->id && $e->payload['status'] === 'ready_for_loading'
        );
        Event::assertDispatched(
            ValidationSubmitted::class,
            fn ($e) => $e->payload['type'] === 'ready_to_ship'
                && $e->payload['type_label'] === 'Siap Kirim'
                && $e->payload['gps_valid'] === true
        );
    }

    // ------------------------------------------------------------ ketahanan

    public function test_a_broken_broadcast_never_breaks_the_action(): void
    {
        Event::listen(ShipmentStatusUpdated::class, function () {
            throw new RuntimeException('reverb mati');
        });
        [, $shipment] = $this->driverWithShipment('assigned');

        $shipment->update(['status' => 'in_transit']);

        $this->assertSame('in_transit', $shipment->fresh()->status->value);
    }

    public function test_realtime_emit_swallows_errors_and_respects_the_switch(): void
    {
        $this->assertTrue(Realtime::emit('ok', fn () => null));
        $this->assertFalse(Realtime::emit('rusak', function () {
            throw new RuntimeException('reverb mati');
        }));

        config(['logitrack.realtime.enabled' => false]);
        $called = false;

        $this->assertFalse(Realtime::emit('mati', function () use (&$called) {
            $called = true;
        }));
        $this->assertFalse($called);
    }

    // ------------------------------------------------------------ data peta dan halaman

    public function test_fleet_snapshot_carries_the_time_of_the_last_point(): void
    {
        [$driver, $shipment] = $this->driverWithShipment('in_transit');

        DriverLocation::create([
            'driver_id' => $driver->id, 'shipment_id' => $shipment->id,
            'latitude' => -6.1266, 'longitude' => 106.7984, 'accuracy' => 8, 'speed' => 10,
            'recorded_at' => now(),
        ]);

        $item = app(FleetService::class)->snapshot()['items'][0];

        $this->assertNotNull($item['recorded_at']);
        $this->assertEqualsWithDelta(-6.1266, $item['lat'], 0.00001);
    }

    public function test_monitoring_page_exposes_the_public_key_but_never_the_secret(): void
    {
        config([
            'broadcasting.connections.reverb.key' => 'KEY-PUBLIK-UJI',
            'broadcasting.connections.reverb.secret' => 'RAHASIA-UJI-JANGAN-BOCOR',
        ]);

        $this->actingAs($this->userWithRole('admin'));

        $this->get('/admin/monitoring')
            ->assertOk()
            ->assertSee('KEY-PUBLIK-UJI', false)
            ->assertSee('vendor/pusher/pusher.min.js', false)
            ->assertDontSee('RAHASIA-UJI-JANGAN-BOCOR', false);
    }
}