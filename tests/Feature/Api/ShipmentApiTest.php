<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeDriver(string $email, string $code): Driver
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole('driver');

        return Driver::create(['user_id' => $user->id, 'driver_code' => $code]);
    }

    private function act(Driver $driver): void
    {
        Sanctum::actingAs($driver->user, ['driver']);
    }

    private function makeCompany(string $name, ?float $lat = -6.1266, ?float $lng = 106.7984): Company
    {
        return Company::create([
            'name' => $name, 'latitude' => $lat, 'longitude' => $lng, 'status' => 'active',
        ]);
    }

    private function makeShipment(array $attrs = [], int $destinations = 1): Shipment
    {
        static $n = 0;
        $n++;

        $shipment = Shipment::create($attrs + [
            'shipment_number' => sprintf('INV-20261108-%04d', 900 + $n),
            'status' => 'assigned',
        ]);

        for ($i = 1; $i <= $destinations; $i++) {
            $shipment->destinations()->create([
                'sequence' => $i, 'company_name' => "PT $i",
                'latitude' => -6.12, 'longitude' => 106.79, 'validation_radius' => 150,
            ]);
        }

        return $shipment;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/shipments')->assertUnauthorized();
    }

    public function test_driver_only_sees_own_shipments(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $b = $this->makeDriver('b@t.test', 'DRV-B');
        $this->makeShipment(['driver_id' => $a->id]);
        $this->makeShipment(['driver_id' => $b->id]);

        $this->act($a);
        $this->getJson('/api/shipments')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonCount(1, 'data.items');
    }

    public function test_driver_cannot_view_other_drivers_shipment(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $b = $this->makeDriver('b@t.test', 'DRV-B');
        $theirs = $this->makeShipment(['driver_id' => $b->id]);

        $this->act($a);
        $this->getJson("/api/shipments/{$theirs->id}")->assertForbidden();
    }

    public function test_active_returns_null_when_none(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');

        $this->act($a);
        $this->getJson('/api/shipments/active')
            ->assertOk()
            ->assertJsonPath('data.shipment', null);
    }

    public function test_driver_creates_shipment_from_company_master(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $c1 = $this->makeCompany('PT Satu');
        $c2 = $this->makeCompany('PT Dua', -6.13, 106.78);

        $this->act($a);
        $res = $this->postJson('/api/shipments', [
            'destinations' => [['company_id' => $c1->id], ['company_id' => $c2->id]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'assigned')
            ->assertJsonPath('data.destinations.0.sequence', 1)
            ->assertJsonPath('data.destinations.1.company_name', 'PT Dua')
            ->assertJsonPath('data.destination_count', 2);

        $this->assertMatchesRegularExpression('/^INV-\d{8}-\d{4}$/', $res->json('data.shipment_number'));
        $this->assertDatabaseHas('shipment_status_histories', ['to_status' => 'assigned']);
    }

    public function test_driver_creates_shipment_with_manual_map_point(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');

        $this->act($a);
        $this->postJson('/api/shipments', [
            'destinations' => [['company_name' => 'Titik Peta', 'latitude' => -6.2, 'longitude' => 106.8]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.destinations.0.validation_radius', config('logitrack.gps.radius'));
    }

    public function test_create_requires_destinations(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');

        $this->act($a);
        $this->postJson('/api/shipments', [])->assertStatus(422)->assertJsonValidationErrors('destinations');
    }

    public function test_manual_destination_requires_coordinates(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');

        $this->act($a);
        $this->postJson('/api/shipments', ['destinations' => [['company_name' => 'Tanpa Titik']]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['destinations.0.latitude', 'destinations.0.longitude']);
    }

    public function test_company_without_coordinates_is_rejected(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $c = $this->makeCompany('PT Belum Diatur', null, null);

        $this->act($a);
        $this->postJson('/api/shipments', ['destinations' => [['company_id' => $c->id]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('destinations.0.company_id');
    }

    public function test_driver_cannot_have_two_active_shipments(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $c = $this->makeCompany('PT Satu');
        $payload = ['destinations' => [['company_id' => $c->id]]];

        $this->act($a);
        $this->postJson('/api/shipments', $payload)->assertCreated();
        $this->postJson('/api/shipments', $payload)->assertStatus(409);
    }

    public function test_driver_can_claim_draft_shipment_by_number(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $draft = $this->makeShipment(['shipment_number' => 'INV-20261108-0777', 'status' => 'draft']);

        $this->act($a);
        $this->postJson('/api/shipments/claim', ['shipment_number' => 'inv-20261108-0777'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'assigned');

        $this->assertDatabaseHas('shipments', ['id' => $draft->id, 'driver_id' => $a->id]);
    }

    public function test_claim_of_other_drivers_shipment_is_conflict(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $b = $this->makeDriver('b@t.test', 'DRV-B');
        $this->makeShipment(['shipment_number' => 'INV-20261108-0778', 'driver_id' => $b->id]);

        $this->act($a);
        $this->postJson('/api/shipments/claim', ['shipment_number' => 'INV-20261108-0778'])->assertStatus(409);
    }

    public function test_claim_unknown_number_or_without_destinations_is_422(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $this->makeShipment(['shipment_number' => 'INV-20261108-0779', 'status' => 'draft'], 0);

        $this->act($a);
        $this->postJson('/api/shipments/claim', ['shipment_number' => 'INV-TIDAK-ADA'])->assertStatus(422);
        $this->postJson('/api/shipments/claim', ['shipment_number' => 'INV-20261108-0779'])->assertStatus(422);
    }

    public function test_update_allowed_before_loading_but_not_after(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $open = $this->makeShipment(['driver_id' => $a->id, 'status' => 'assigned']);

        $this->act($a);
        $this->putJson("/api/shipments/{$open->id}", ['cargo_type' => 'Elektronik', 'return_to_warehouse' => true])
            ->assertOk()
            ->assertJsonPath('data.cargo_type', 'Elektronik')
            ->assertJsonPath('data.return_to_warehouse', true);

        $open->update(['status' => 'loading']);
        $this->putJson("/api/shipments/{$open->id}", ['cargo_type' => 'Lain'])->assertForbidden();
    }

    public function test_add_destinations_appends_sequence(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $s = $this->makeShipment(['driver_id' => $a->id], 2);

        $this->act($a);
        $this->postJson("/api/shipments/{$s->id}/destinations", [
            'destinations' => [['company_name' => 'Titik Baru', 'latitude' => -6.2, 'longitude' => 106.8]],
        ])
            ->assertCreated()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.2.sequence', 3);

        $this->getJson("/api/shipments/{$s->id}/destinations")->assertOk()->assertJsonCount(3, 'data.items');
    }
}