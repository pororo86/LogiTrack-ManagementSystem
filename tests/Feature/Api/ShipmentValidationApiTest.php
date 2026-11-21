<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use App\Models\ValidationPhoto;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentValidationApiTest extends TestCase
{
    use RefreshDatabase;

    private const D1 = [-6.1266, 106.7984];
    private const D2 = [-6.1270, 106.7828];
    private const WH = [-6.3070, 107.1720];
    private const FAR = [-6.2, 106.8];

    private Driver $driver;

    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake(config('logitrack.photo.disk'));
        config([
            'logitrack.gps.max_age_seconds' => 900,
            'logitrack.gps.max_accuracy' => 100,
            'logitrack.gps.radius' => 150,
        ]);

        $this->driver = $this->makeDriver('a@t.test', 'DRV-A');
        $this->shipment = $this->makeShipment($this->driver, 'assigned');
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
        $wh = Company::create([
            'name' => 'Warehouse', 'type' => 'warehouse', 'latitude' => self::WH[0],
            'longitude' => self::WH[1], 'validation_radius' => 200, 'status' => 'active',
        ]);

        $s = Shipment::create([
            'shipment_number' => sprintf('INV-20261108-%04d', Shipment::withTrashed()->count() + 1),
            'driver_id' => $driver->id, 'warehouse_id' => $wh->id, 'status' => $status,
        ]);

        foreach ([self::D1, self::D2] as $i => [$lat, $lng]) {
            $s->destinations()->create([
                'sequence' => $i + 1, 'company_name' => 'PT '.($i + 1),
                'latitude' => $lat, 'longitude' => $lng, 'validation_radius' => 150,
            ]);
        }

        return $s;
    }

    /** Kirim validasi. Posisi driver = titik $at digeser sekitar 11 m. */
    private function submit(string $type, array $at, array $extra = [], ?Shipment $shipment = null)
    {
        $shipment ??= $this->shipment;

        $payload = array_filter(array_merge([
            'validation_type' => $type,
            'latitude' => $at[0] + 0.0001,
            'longitude' => $at[1],
            'accuracy' => 8,
            'captured_at' => now()->toIso8601String(),
            'photo' => UploadedFile::fake()->image('p.jpg', 800, 600),
        ], $extra), fn ($v) => $v !== null);

        return $this->post("/api/shipments/{$shipment->id}/validations", $payload, ['Accept' => 'application/json']);
    }

    public function test_ready_to_ship_moves_status_and_stores_photo(): void
    {
        $this->submit('ready_to_ship', self::FAR)
            ->assertCreated()
            ->assertJsonPath('data.validation.status_after', 'ready_for_loading')
            ->assertJsonPath('data.shipment.status.value', 'ready_for_loading')
            ->assertJsonPath('data.shipment.next_action', 'loaded');

        $this->assertDatabaseHas('shipment_validations', [
            'shipment_id' => $this->shipment->id, 'validation_type' => 'ready_to_ship', 'gps_valid' => true,
        ]);
        $this->assertDatabaseHas('shipment_status_histories', [
            'shipment_id' => $this->shipment->id, 'to_status' => 'ready_for_loading',
        ]);
        $this->assertDatabaseCount('validation_photos', 1);

        $photo = ValidationPhoto::first();
        Storage::disk(config('logitrack.photo.disk'))->assertExists($photo->file_path);
        $this->assertStringNotContainsString('p.jpg', $photo->file_path); // nama file acak
        $this->assertSame('image/jpeg', $photo->mime_type);
    }

    public function test_wrong_status_is_conflict(): void
    {
        $this->submit('loaded', self::FAR)
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.reason', 'invalid_status')
            ->assertJsonPath('errors.current_status', 'assigned');
    }

    public function test_client_gps_valid_flag_is_ignored(): void
    {
        $this->shipment->update(['status' => 'in_transit']);

        $this->submit('arrived', self::FAR, ['gps_valid' => 'true', 'valid' => true])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'gps_out_of_radius');

        $this->assertDatabaseCount('shipment_validations', 0);
        $this->assertSame('in_transit', $this->shipment->fresh()->status->value);
    }

    public function test_arrived_inside_radius_is_accepted(): void
    {
        $this->shipment->update(['status' => 'in_transit']);

        $res = $this->submit('arrived', self::D1)
            ->assertCreated()
            ->assertJsonPath('data.validation.gps_valid', true)
            ->assertJsonPath('data.shipment.status.value', 'arrived');

        $this->assertLessThan(150, $res->json('data.validation.distance_from_destination'));
        $this->assertDatabaseHas('shipment_destinations', ['sequence' => 1, 'status' => 'arrived']);
    }

    public function test_poor_accuracy_is_rejected(): void
    {
        $this->submit('ready_to_ship', self::FAR, ['accuracy' => 150])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'gps_accuracy_poor');

        $this->assertDatabaseCount('shipment_validations', 0);
    }

    public function test_stale_timestamp_is_rejected(): void
    {
        $this->submit('ready_to_ship', self::FAR, ['captured_at' => now()->subMinutes(30)->toIso8601String()])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'timestamp_too_old');
    }

    public function test_future_timestamp_is_rejected(): void
    {
        $this->submit('ready_to_ship', self::FAR, ['captured_at' => now()->addMinutes(10)->toIso8601String()])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'timestamp_future');
    }

    public function test_photo_is_required_for_ready_to_ship(): void
    {
        $this->submit('ready_to_ship', self::FAR, ['photo' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');
    }

    public function test_photo_is_optional_for_loading(): void
    {
        $this->shipment->update(['status' => 'ready_for_loading']);

        $this->submit('loading', self::FAR, ['photo' => null])
            ->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'loading');

        $this->assertDatabaseCount('validation_photos', 0);
    }

    public function test_file_that_is_not_an_image_is_rejected(): void
    {
        $this->submit('ready_to_ship', self::FAR, ['photo' => UploadedFile::fake()->create('evil.jpg', 20, 'image/jpeg')])
            ->assertStatus(422);

        $this->assertDatabaseCount('shipment_validations', 0);
    }

    public function test_oversized_photo_is_rejected(): void
    {
        $this->submit('ready_to_ship', self::FAR, ['photo' => UploadedFile::fake()->image('big.jpg', 800, 600)->size(3000)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');
    }

    public function test_driver_cannot_validate_other_drivers_shipment(): void
    {
        $other = $this->makeDriver('b@t.test', 'DRV-B');
        $theirs = $this->makeShipment($other, 'assigned');

        $this->submit('ready_to_ship', self::FAR, [], $theirs)->assertForbidden();
        $this->assertDatabaseCount('shipment_validations', 0);
    }

    public function test_double_submit_is_conflict(): void
    {
        $this->submit('ready_to_ship', self::FAR)->assertCreated();
        $this->submit('ready_to_ship', self::FAR)->assertStatus(409);

        $this->assertDatabaseCount('shipment_validations', 1);
    }

    public function test_full_delivery_flow_with_two_destinations_and_warehouse(): void
    {
        $vehicle = Vehicle::create([
            'vehicle_code' => 'V1', 'plate_number' => 'B 1 X', 'type' => 'Truk Box', 'status' => 'ready',
        ]);
        $this->driver->update(['vehicle_id' => $vehicle->id]);
        $this->shipment->update(['vehicle_id' => $vehicle->id]);

        $this->submit('ready_to_ship', self::FAR)->assertCreated();
        $this->submit('loaded', self::FAR)->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'loaded')
            ->assertJsonPath('data.shipment.next_action', 'start');

        $this->postJson("/api/shipments/{$this->shipment->id}/start")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'in_transit');
        $this->assertSame('on_delivery', $this->driver->fresh()->status->value);
        $this->assertSame('on_duty', $vehicle->fresh()->status->value);
        $this->assertNotNull($this->shipment->fresh()->start_time);

        // Tujuan 1
        $this->submit('arrived', self::D1)->assertCreated();
        $this->submit('unloaded', self::D1)->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'next_destination')
            ->assertJsonPath('data.shipment.progress.done', 1)
            ->assertJsonPath('data.shipment.next_action', 'choose_next');
        $this->submit('departure', self::FAR, ['next_step' => 'next_destination'])->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'in_transit');

        // Tujuan 2 (terakhir): tidak ada lagi next_destination
        $this->submit('arrived', self::D2)->assertCreated();
        $this->submit('unloaded', self::D2)->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'unloaded')
            ->assertJsonPath('data.shipment.progress.percent', 100);

        // Kembali ke warehouse
        $this->submit('departure', self::FAR, ['next_step' => 'warehouse'])->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'warehouse');
        $this->submit('warehouse', self::WH)->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'completed');

        $this->assertNotNull($this->shipment->fresh()->completed_at);
        $this->assertSame('available', $this->driver->fresh()->status->value);
        $this->assertSame('ready', $vehicle->fresh()->status->value);
        $this->assertDatabaseCount('validation_photos', 9);
    }

    public function test_departure_to_warehouse_skips_pending_destinations(): void
    {
        $this->shipment->update(['status' => 'next_destination']);
        $this->shipment->destinations()->where('sequence', 1)->update(['status' => 'completed']);

        $this->submit('departure', self::FAR, ['next_step' => 'warehouse'])
            ->assertCreated()
            ->assertJsonPath('data.shipment.status.value', 'warehouse');

        $this->assertDatabaseHas('shipment_destinations', ['sequence' => 2, 'status' => 'skipped']);
    }

    public function test_departure_to_next_destination_requires_a_pending_destination(): void
    {
        $this->shipment->update(['status' => 'unloaded']);
        $this->shipment->destinations()->update(['status' => 'completed']);

        $this->submit('departure', self::FAR, ['next_step' => 'next_destination'])
            ->assertStatus(409)
            ->assertJsonPath('errors.reason', 'invalid_status');
    }

    public function test_complete_without_warehouse_after_last_destination(): void
    {
        $this->shipment->update(['status' => 'unloaded']);
        $this->shipment->destinations()->update(['status' => 'completed']);

        $this->postJson("/api/shipments/{$this->shipment->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'completed');
    }

    public function test_complete_from_wrong_status_is_conflict(): void
    {
        $this->shipment->update(['status' => 'in_transit']);

        $this->postJson("/api/shipments/{$this->shipment->id}/complete")->assertStatus(409);
    }

    public function test_start_requires_loaded_and_is_idempotent(): void
    {
        $this->postJson("/api/shipments/{$this->shipment->id}/start")->assertStatus(409);

        $this->shipment->update(['status' => 'in_transit', 'start_time' => now()]);
        $this->postJson("/api/shipments/{$this->shipment->id}/start")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'in_transit');
    }
}