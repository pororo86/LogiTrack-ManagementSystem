<?php

namespace Tests\Feature\Api;

use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AvailableShipmentsApiTest extends TestCase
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

    private function draft(string $number, array $destinationNames = ['PT Uji'], array $extra = []): Shipment
    {
        $shipment = Shipment::create($extra + ['shipment_number' => $number, 'status' => 'draft']);

        foreach ($destinationNames as $i => $name) {
            $shipment->destinations()->create([
                'sequence' => $i + 1, 'company_name' => $name,
                'latitude' => -6.12, 'longitude' => 106.79, 'validation_radius' => 150,
            ]);
        }

        return $shipment;
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/shipments/available')->assertUnauthorized();
    }

    public function test_lists_only_unassigned_drafts_that_have_destinations(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $b = $this->makeDriver('b@t.test', 'DRV-B');

        $this->draft('INV-20261110-0001', ['PT Satu', 'PT Dua']);
        $this->draft('INV-20261110-0002', []);                                        // tanpa tujuan
        $this->draft('INV-20261110-0003', ['PT Tiga'], ['driver_id' => $b->id]);      // sudah milik driver lain
        $this->draft('INV-20261110-0004', ['PT Empat'], ['status' => 'assigned']);    // bukan draft

        $this->act($a);
        $this->getJson('/api/shipments/available')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.shipment_number', 'INV-20261110-0001')
            ->assertJsonPath('data.items.0.destination_count', 2)
            ->assertJsonPath('data.items.0.destinations.1.company_name', 'PT Dua')
            ->assertJsonPath('data.has_active', false);
    }

    public function test_search_matches_number_and_destination_name(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $this->draft('INV-20261110-0001', ['PT Anggana']);
        $this->draft('INV-20261110-0002', ['PT Wahana']);

        $this->act($a);
        $this->getJson('/api/shipments/available?search=0002')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/shipments/available?search=wahana')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.shipment_number', 'INV-20261110-0002');
        $this->getJson('/api/shipments/available?search='.urlencode('%'))->assertJsonCount(0, 'data.items');
    }

    public function test_has_active_flag_when_driver_already_has_a_shipment(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $this->draft('INV-20261110-0001');
        $this->draft('INV-20261110-0002', ['PT Aktif'], ['status' => 'assigned', 'driver_id' => $a->id]);

        $this->act($a);
        $this->getJson('/api/shipments/available')->assertOk()->assertJsonPath('data.has_active', true);
    }

    public function test_claimed_shipment_disappears_for_other_drivers(): void
    {
        $a = $this->makeDriver('a@t.test', 'DRV-A');
        $b = $this->makeDriver('b@t.test', 'DRV-B');
        $this->draft('INV-20261110-0010');

        $this->act($a);
        $this->postJson('/api/shipments/claim', ['shipment_number' => 'INV-20261110-0010'])->assertOk();

        $this->act($b);
        $this->getJson('/api/shipments/available')->assertOk()->assertJsonCount(0, 'data.items');
    }
}