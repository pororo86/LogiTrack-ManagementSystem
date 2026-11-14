<?php

namespace Tests\Feature\Api;

use App\Models\Driver;
use App\Models\Shipment;
use App\Models\ShipmentValidation;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfflineValidationApiTest extends TestCase
{
    use RefreshDatabase;

    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake(config('logitrack.photo.disk'));
        config([
            'logitrack.gps.max_age_seconds' => 900,
            'logitrack.gps.max_age_queued_seconds' => 21600,
            'logitrack.gps.max_accuracy' => 100,
        ]);

        $user = User::factory()->create(['email' => 'a@t.test']);
        $user->assignRole('driver');
        $driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-A']);

        $this->shipment = Shipment::create([
            'shipment_number' => 'INV-20261110-0001',
            'driver_id' => $driver->id,
            'status' => 'assigned',
        ]);

        Sanctum::actingAs($user, ['driver']);
    }

    /** Validasi "ready_to_ship" (tanpa geofence) dengan field tambahan. */
    private function send(array $extra = [])
    {
        $payload = array_merge([
            'validation_type' => 'ready_to_ship',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'accuracy' => 8,
            'captured_at' => now()->toIso8601String(),
            'photo' => UploadedFile::fake()->image('p.jpg', 800, 600),
        ], $extra);

        return $this->post("/api/shipments/{$this->shipment->id}/validations", $payload, ['Accept' => 'application/json']);
    }

    public function test_resending_the_same_client_uuid_is_not_processed_twice(): void
    {
        $uuid = 'aaaaaaaa-1111-4222-8333-bbbbbbbbbbbb';

        $first = $this->send(['client_uuid' => $uuid])->assertCreated();
        $second = $this->send(['client_uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('message', 'Validasi sudah tercatat sebelumnya');

        $this->assertSame($first->json('data.validation.id'), $second->json('data.validation.id'));
        $this->assertDatabaseCount('shipment_validations', 1);
        $this->assertDatabaseCount('validation_photos', 1);
        $this->assertSame('ready_for_loading', $this->shipment->fresh()->status->value);
    }

    public function test_replay_is_answered_even_when_the_timestamp_is_now_outside_the_window(): void
    {
        $uuid = 'cccccccc-1111-4222-8333-dddddddddddd';

        $this->send(['client_uuid' => $uuid, 'captured_at' => now()->subSeconds(10)->toIso8601String()])
            ->assertCreated();

        // Kiriman ulang tanpa flag queued, dengan waktu yang sudah lewat jendela normal.
        $this->send(['client_uuid' => $uuid, 'captured_at' => now()->subHours(2)->toIso8601String()])
            ->assertOk();

        $this->assertDatabaseCount('shipment_validations', 1);
    }

    public function test_old_capture_is_rejected_normally_but_accepted_when_queued(): void
    {
        $old = now()->subHours(2)->toIso8601String();

        $this->send(['captured_at' => $old])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'timestamp_too_old');
        $this->assertDatabaseCount('shipment_validations', 0);

        $this->send(['captured_at' => $old, 'queued' => '1', 'client_uuid' => 'eeeeeeee-1111-4222-8333-ffffffffffff'])
            ->assertCreated();

        $v = ShipmentValidation::firstOrFail();
        // Waktu server (received_at) dan waktu perangkat (captured_at) sama-sama tersimpan.
        $this->assertGreaterThan(3600, $v->received_at->timestamp - $v->captured_at->timestamp);
    }

    public function test_queued_window_has_a_limit_and_the_future_is_never_accepted(): void
    {
        $this->send(['captured_at' => now()->subHours(7)->toIso8601String(), 'queued' => '1'])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'timestamp_too_old');

        $this->send(['captured_at' => now()->addMinutes(10)->toIso8601String(), 'queued' => '1'])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'timestamp_future');
    }

    public function test_client_uuid_is_validated(): void
    {
        $this->send(['client_uuid' => 'tidak valid!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('client_uuid');
    }

    public function test_requests_without_client_uuid_still_work_as_before(): void
    {
        $this->send()->assertCreated();

        $this->assertNull(ShipmentValidation::firstOrFail()->client_uuid);
    }

    public function test_complete_is_idempotent(): void
    {
        $this->shipment->update(['status' => 'unloaded']);

        $this->postJson("/api/shipments/{$this->shipment->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'completed');

        $this->postJson("/api/shipments/{$this->shipment->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'completed');
    }
}