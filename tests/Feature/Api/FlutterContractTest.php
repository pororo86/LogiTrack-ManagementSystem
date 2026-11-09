<?php

namespace Tests\Feature\Api;

use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FlutterContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeDriver(array $attrs = []): Driver
    {
        $user = User::factory()->create(['email' => 'd@t.test']);
        $user->assignRole('driver');
        $driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-X'] + $attrs);
        Sanctum::actingAs($user, ['driver']);

        return $driver;
    }

    private function makeShipment(Driver $driver, string $status, array $extra = []): Shipment
    {
        static $n = 0;
        $n++;

        $createdAt = $extra['created_at'] ?? null;
        unset($extra['created_at']);

        $shipment = Shipment::create($extra + [
            'shipment_number' => sprintf('INV-20261108-%04d', $n),
            'driver_id' => $driver->id,
            'status' => $status,
        ]);

        if ($createdAt) {
            $shipment->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
        }

        return $shipment;
    }

    public function test_vehicle_list_has_all_vehicles_with_labels_and_availability(): void
    {
        Vehicle::create([
            'vehicle_code' => 'VH-001', 'plate_number' => 'B 1 X', 'type' => 'Truk Engkel',
            'brand' => 'Mitsubishi', 'model' => 'Canter', 'capacity_kg' => 5000, 'status' => 'ready',
        ]);
        $own = Vehicle::create([
            'vehicle_code' => 'VH-002', 'plate_number' => 'B 2 X', 'type' => 'Truk Dobel',
            'brand' => 'Mitsubishi', 'model' => 'Canter', 'capacity_kg' => 7500, 'status' => 'on_duty',
        ]);
        Vehicle::create([
            'vehicle_code' => 'VH-003', 'plate_number' => 'B 3 X', 'type' => 'Pickup',
            'capacity_kg' => 800, 'status' => 'maintenance',
        ]);
        $this->makeDriver(['vehicle_id' => $own->id]);

        $this->getJson('/api/vehicles')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.vehicle_code', 'VH-001')
            ->assertJsonPath('data.items.0.name', 'Mitsubishi Canter')
            ->assertJsonPath('data.items.0.capacity_label', '5 Ton')
            ->assertJsonPath('data.items.0.available', true)
            ->assertJsonPath('data.items.1.capacity_label', '7,5 Ton')
            ->assertJsonPath('data.items.1.available', true)   // kendaraan milik driver sendiri
            ->assertJsonPath('data.items.2.capacity_label', '800 kg')
            ->assertJsonPath('data.items.2.available', false);
    }

    public function test_display_status_and_filters_match_history_screen(): void
    {
        $d = $this->makeDriver();
        $this->makeShipment($d, 'completed');
        $this->makeShipment($d, 'cancelled');
        $this->makeShipment($d, 'in_transit', ['eta_at' => now()->subHour()]);
        $this->makeShipment($d, 'assigned', ['eta_at' => now()->addHour()]);

        foreach (['Selesai' => 1, 'Gagal' => 1, 'Terlambat' => 1, 'Berjalan' => 1] as $label => $count) {
            $this->getJson('/api/shipments?display_status='.$label)
                ->assertOk()
                ->assertJsonPath('data.meta.total', $count);
        }

        $this->getJson('/api/shipments?display_status=Terlambat')
            ->assertJsonPath('data.items.0.display_status', 'Terlambat')
            ->assertJsonPath('data.items.0.is_late', true);
    }

    public function test_search_by_number_escapes_wildcards(): void
    {
        $d = $this->makeDriver();
        $this->makeShipment($d, 'completed');
        $this->makeShipment($d, 'completed');

        $numbers = Shipment::orderBy('shipment_number')->pluck('shipment_number');
        $needle = substr($numbers[1], -4);

        $this->getJson('/api/shipments?search='.$needle)->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/shipments?search='.urlencode('%'))->assertJsonPath('data.meta.total', 0);
    }

    public function test_driver_can_update_profile_but_not_email(): void
    {
        $this->makeDriver(['phone' => '0811']);

        $this->putJson('/api/me', [
            'name' => 'Budi Santoso',
            'phone' => '+62 812-3456-7890',
            'company_name' => 'PT Sumber Makmur',
            'email' => 'hack@t.test',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Budi Santoso')
            ->assertJsonPath('data.email', 'd@t.test')
            ->assertJsonPath('data.driver.company_name', 'PT Sumber Makmur');

        $this->assertDatabaseHas('users', ['email' => 'd@t.test', 'name' => 'Budi Santoso', 'phone' => '+62 812-3456-7890']);
        $this->assertDatabaseHas('drivers', ['phone' => '+62 812-3456-7890', 'company_name' => 'PT Sumber Makmur']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile.updated']);
    }

    public function test_profile_update_is_validated(): void
    {
        $this->makeDriver();

        $this->putJson('/api/me', ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->putJson('/api/me', ['phone' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_shipment_company_name_defaults_to_driver_company(): void
    {
        $d = $this->makeDriver(['company_name' => 'PT Sumber Makmur']);
        $payload = ['destinations' => [['company_name' => 'Titik', 'latitude' => -6.2, 'longitude' => 106.8]]];

        $this->postJson('/api/shipments', $payload)
            ->assertCreated()
            ->assertJsonPath('data.company_name', 'PT Sumber Makmur');

        Shipment::where('driver_id', $d->id)->update(['status' => 'completed']);

        $this->postJson('/api/shipments', $payload + ['company_name' => 'PT Lain'])
            ->assertCreated()
            ->assertJsonPath('data.company_name', 'PT Lain');
    }

    public function test_report_summary_matches_report_screen(): void
    {
        $d = $this->makeDriver();
        $vehicle = Vehicle::create([
            'vehicle_code' => 'V1', 'plate_number' => 'B 1 X', 'type' => 'Truk', 'status' => 'ready',
        ]);

        $this->makeShipment($d, 'completed', ['vehicle_id' => $vehicle->id]);
        $this->makeShipment($d, 'completed', ['vehicle_id' => $vehicle->id]);
        $this->makeShipment($d, 'cancelled', ['failure_category' => 'receiver_absent']);
        $this->makeShipment($d, 'assigned');
        $this->makeShipment($d, 'completed', ['created_at' => now()->subDays(60)]); // di luar periode

        $res = $this->getJson('/api/reports/summary?days=30')
            ->assertOk()
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.success', 2)
            ->assertJsonPath('data.failed', 1)
            ->assertJsonPath('data.in_progress', 1)
            ->assertJsonPath('data.success_rate', 67)
            ->assertJsonCount(30, 'data.daily')
            ->assertJsonPath('data.vehicles.0.plate_number', 'B 1 X')
            ->assertJsonPath('data.vehicles.0.count', 2)
            ->assertJsonPath('data.failures.reasons.0.code', 'receiver_absent')
            ->assertJsonPath('data.failures.reasons.0.label', 'Penerima tidak ada');

        $this->assertSame(4, array_sum(array_column($res->json('data.daily'), 'count')));
    }
}