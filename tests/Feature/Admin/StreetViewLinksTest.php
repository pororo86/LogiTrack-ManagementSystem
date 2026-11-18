<?php

namespace Tests\Feature\Admin;

use App\Models\Company;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Models\ShipmentValidation;
use App\Models\User;
use App\Services\FleetService;
use Database\Seeders\RolePermissionSeeder;
use FilesystemIterator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class StreetViewLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function driver(): Driver
    {
        $user = User::factory()->create();
        $user->assignRole('driver');

        return Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-'.$user->id]);
    }

    private function shipmentWithDestination(Driver $driver, string $status = 'in_transit'): Shipment
    {
        $shipment = Shipment::create([
            'shipment_number' => 'INV-20261112-0001', 'driver_id' => $driver->id, 'status' => $status,
        ]);

        $shipment->destinations()->create([
            'sequence' => 1, 'company_name' => 'PT Uji', 'latitude' => -6.126617,
            'longitude' => 106.798412, 'validation_radius' => 150,
        ]);

        return $shipment;
    }

    public function test_shipment_detail_links_destinations_warehouse_and_proof_locations(): void
    {
        $warehouse = Company::create([
            'name' => 'Warehouse Uji', 'type' => 'warehouse',
            'latitude' => -6.307, 'longitude' => 107.172, 'status' => 'active',
        ]);
        $driver = $this->driver();
        $shipment = $this->shipmentWithDestination($driver);
        $shipment->update(['warehouse_id' => $warehouse->id]);

        ShipmentValidation::create([
            'shipment_id' => $shipment->id, 'driver_id' => $driver->id, 'validation_type' => 'arrived',
            'latitude' => -6.1267, 'longitude' => 106.7985, 'accuracy' => 8, 'gps_valid' => true,
            'captured_at' => now(), 'received_at' => now(),
        ]);

        $this->actingAs($this->admin());

        $this->get("/admin/shipments/{$shipment->id}")
            ->assertOk()
            ->assertSee('Lihat Street View')
            ->assertSee('Street View warehouse')
            ->assertSee('Street View lokasi bukti')
            ->assertSee('viewpoint=-6.126617%2C106.798412', false)
            ->assertSee('viewpoint=-6.307000%2C107.172000', false);
    }

    public function test_fleet_snapshot_carries_heading_and_destination_coordinates(): void
    {
        $driver = $this->driver();
        $shipment = $this->shipmentWithDestination($driver);

        DriverLocation::create([
            'driver_id' => $driver->id, 'shipment_id' => $shipment->id,
            'latitude' => -6.1266, 'longitude' => 106.7984, 'accuracy' => 8,
            'speed' => 10, 'heading' => 90, 'recorded_at' => now(),
        ]);

        Cache::flush();
        $item = app(FleetService::class)->snapshot()['items'][0];

        $this->assertSame('PT Uji', $item['destination']);
        $this->assertEqualsWithDelta(-6.126617, $item['destination_lat'], 0.000001);
        $this->assertEqualsWithDelta(106.798412, $item['destination_lng'], 0.000001);
        $this->assertSame(90.0, $item['heading']);
    }

    public function test_company_list_offers_street_view_only_when_coordinates_exist(): void
    {
        Company::create([
            'name' => 'PT Ada Titik', 'latitude' => -6.1266, 'longitude' => 106.7984, 'status' => 'active',
        ]);
        Company::create(['name' => 'PT Belum Diatur', 'status' => 'needs_verification']);

        $this->actingAs($this->admin());

        $this->get('/admin/companies')
            ->assertOk()
            ->assertSee('Street View')
            ->assertSee('viewpoint=-6.126600%2C106.798400', false)
            ->assertDontSee('viewpoint=0.000000', false);
    }

    public function test_monitoring_map_script_builds_keyless_street_view_links(): void
    {
        $this->actingAs($this->admin());

        $this->get('/admin/monitoring')
            ->assertOk()
            ->assertSee('function svUrl', false)
            ->assertSee('map_action=pano', false);
    }

    public function test_project_never_calls_paid_google_maps_apis(): void
    {
        $forbidden = ['maps.googleapis.com', 'GOOGLE_MAPS_API_KEY', 'maps/embed/v1', 'streetviewpublish'];

        foreach (['app', 'resources/views', 'config', 'routes'] as $dir) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (! $file->isFile() || ! preg_match('/\.(php|js)$/', $file->getFilename())) {
                    continue;
                }

                $content = (string) file_get_contents($file->getPathname());

                foreach ($forbidden as $needle) {
                    $this->assertStringNotContainsString(
                        $needle,
                        $content,
                        "{$file->getPathname()} memuat \"{$needle}\": layanan Google berbayar tidak boleh dipakai."
                    );
                }
            }
        }
    }
}