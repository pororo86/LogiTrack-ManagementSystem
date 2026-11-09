<?php

namespace Tests\Feature\Admin;

use App\Enums\FailureCategory;
use App\Exceptions\ShipmentRuleException;
use App\Filament\Resources\ShipmentResource\Pages\CreateShipment;
use App\Models\Company;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Models\ShipmentStatusHistory;
use App\Models\ShipmentValidation;
use App\Models\User;
use App\Models\ValidationPhoto;
use App\Models\Vehicle;
use App\Services\ShipmentService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ShipmentAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function company(string $name, float $lat = -6.1266, float $lng = 106.7984): Company
    {
        return Company::create([
            'name' => $name, 'latitude' => $lat, 'longitude' => $lng,
            'validation_radius' => 150, 'status' => 'active',
        ]);
    }

    /** Shipment lengkap: tujuan, riwayat, bukti foto, dan jejak lokasi. */
    private function fullShipment(): Shipment
    {
        $driverUser = $this->userWithRole('driver');
        $vehicle = Vehicle::create(['vehicle_code' => 'V1', 'plate_number' => 'B 1 X', 'type' => 'Truk', 'status' => 'on_duty']);
        $driver = Driver::create([
            'user_id' => $driverUser->id, 'driver_code' => 'DRV-T', 'vehicle_id' => $vehicle->id, 'status' => 'on_delivery',
        ]);
        $warehouse = Company::create([
            'name' => 'Warehouse', 'type' => 'warehouse', 'latitude' => -6.3, 'longitude' => 107.1,
            'validation_radius' => 200, 'status' => 'active',
        ]);

        $shipment = Shipment::create([
            'shipment_number' => 'INV-20261109-0001', 'driver_id' => $driver->id, 'vehicle_id' => $vehicle->id,
            'warehouse_id' => $warehouse->id, 'status' => 'in_transit',
        ]);

        $dest = $shipment->destinations()->create([
            'sequence' => 1, 'company_name' => 'PT Uji Satu', 'city' => 'Jakarta Utara',
            'latitude' => -6.1266, 'longitude' => 106.7984, 'validation_radius' => 150,
        ]);

        foreach (['assigned', 'ready_for_loading', 'in_transit'] as $to) {
            ShipmentStatusHistory::create(['shipment_id' => $shipment->id, 'to_status' => $to, 'note' => 'uji']);
        }

        $validation = ShipmentValidation::create([
            'shipment_id' => $shipment->id, 'destination_id' => $dest->id, 'driver_id' => $driver->id,
            'validation_type' => 'arrived', 'latitude' => -6.1267, 'longitude' => 106.7985, 'accuracy' => 8,
            'distance_from_destination' => 12.3, 'validation_radius' => 150, 'gps_valid' => true,
            'captured_at' => now(), 'received_at' => now(),
        ]);

        Storage::disk('local')->put('validations/test.jpg', 'fake-image-bytes');
        ValidationPhoto::create([
            'validation_id' => $validation->id, 'disk' => 'local', 'file_path' => 'validations/test.jpg',
            'mime_type' => 'image/jpeg', 'file_size' => 16,
        ]);

        foreach ([0, 1, 2] as $i) {
            DriverLocation::create([
                'driver_id' => $driver->id, 'shipment_id' => $shipment->id,
                'latitude' => -6.12 - 0.001 * $i, 'longitude' => 106.79, 'accuracy' => 8,
                'recorded_at' => now()->subMinutes(10 - $i),
            ]);
        }

        return $shipment;
    }

    // ------------------------------------------------------------ halaman

    public function test_admin_can_open_list_create_and_detail_pages(): void
    {
        $shipment = $this->fullShipment();
        $this->actingAs($this->userWithRole('admin'));

        $this->get('/admin/shipments')->assertOk()->assertSee('INV-20261109-0001');
        $this->get('/admin/shipments/create')->assertOk();
        $this->get("/admin/shipments/{$shipment->id}")
            ->assertOk()
            ->assertSee('INV-20261109-0001')
            ->assertSee('shipment-map-'.$shipment->id)
            ->assertSee('Riwayat Perjalanan')
            ->assertSee('Tiba di Lokasi')          // jenis validasi
            ->assertSee('Lihat Street View');
    }

    public function test_staff_can_open_pages_and_driver_cannot(): void
    {
        $shipment = $this->fullShipment();

        $this->actingAs($this->userWithRole('staff'));
        $this->get('/admin/shipments')->assertOk();
        $this->get("/admin/shipments/{$shipment->id}")->assertOk();

        $driver = $shipment->driver->user;
        $this->actingAs($driver);
        $this->get('/admin/shipments')->assertForbidden();
    }

    // ------------------------------------------------------------ foto bukti

    public function test_validation_photo_is_served_only_to_authorized_users(): void
    {
        $this->fullShipment();
        $photo = ValidationPhoto::first();

        $this->get(route('media.validation-photo', $photo))->assertForbidden();   // tamu

        $this->actingAs($this->userWithRole('driver'));
        $this->get(route('media.validation-photo', $photo))->assertForbidden();   // driver

        $this->actingAs($this->userWithRole('admin'));
        $this->get(route('media.validation-photo', $photo))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_missing_photo_file_returns_404(): void
    {
        $this->fullShipment();
        $photo = ValidationPhoto::first();
        Storage::disk('local')->delete($photo->file_path);

        $this->actingAs($this->userWithRole('admin'));
        $this->get(route('media.validation-photo', $photo))->assertNotFound();
    }

    // ------------------------------------------------------------ service

    public function test_admin_creates_draft_with_destination_snapshot(): void
    {
        $admin = $this->userWithRole('admin');
        $c1 = $this->company('PT Satu');
        $c2 = $this->company('PT Dua', -6.13, 106.78);

        $shipment = app(ShipmentService::class)->createDraftByAdmin($admin, [
            'shipment_number' => 'INV-20261109-0777',
            'destinations' => [['company_id' => $c1->id], ['company_id' => $c2->id]],
            'cargo_type' => 'Elektronik',
        ]);

        $this->assertSame('draft', $shipment->status->value);
        $this->assertNull($shipment->driver_id);
        $this->assertSame($admin->id, $shipment->created_by);
        $this->assertSame(['PT Satu', 'PT Dua'], $shipment->destinations->pluck('company_name')->all());
        $this->assertSame([1, 2], $shipment->destinations->pluck('sequence')->all());
        $this->assertDatabaseHas('shipment_status_histories', ['shipment_id' => $shipment->id, 'to_status' => 'draft']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shipment.created_by_admin']);
    }

    public function test_cancel_marks_shipment_failed_and_frees_driver_and_vehicle(): void
    {
        $shipment = $this->fullShipment();
        $admin = $this->userWithRole('admin');

        app(ShipmentService::class)->cancel($shipment, $admin, FailureCategory::ReceiverAbsent, 'Penerima tidak ada di lokasi');

        $shipment->refresh();
        $this->assertSame('cancelled', $shipment->status->value);
        $this->assertSame('receiver_absent', $shipment->failure_category->value);
        $this->assertSame('Gagal', $shipment->display_status);
        $this->assertSame('available', $shipment->driver->fresh()->status->value);
        $this->assertSame('ready', $shipment->vehicle->fresh()->status->value);
        $this->assertDatabaseHas('shipment_status_histories', ['shipment_id' => $shipment->id, 'to_status' => 'cancelled']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'shipment.cancelled']);
    }

    public function test_finished_shipment_cannot_be_cancelled(): void
    {
        $shipment = $this->fullShipment();
        $shipment->update(['status' => 'completed']);

        $this->expectException(ShipmentRuleException::class);

        app(ShipmentService::class)->cancel($shipment, $this->userWithRole('admin'), FailureCategory::Operational, 'x');
    }

    public function test_admin_update_sets_eta_and_makes_shipment_late(): void
    {
        $shipment = $this->fullShipment();

        app(ShipmentService::class)->adminUpdate($shipment, $this->userWithRole('admin'), [
            'eta_at' => now()->subHour(), 'cargo_type' => 'Elektronik',
        ]);

        $shipment->refresh();
        $this->assertSame('Elektronik', $shipment->cargo_type);
        $this->assertTrue($shipment->is_late);
        $this->assertSame('Terlambat', $shipment->display_status);
    }

    // ------------------------------------------------------------ form Filament

    public function test_create_form_creates_draft_through_service(): void
    {
        $admin = $this->userWithRole('admin');
        $c1 = $this->company('PT Satu');
        $c2 = $this->company('PT Dua', -6.13, 106.78);
        $this->actingAs($admin);

        Livewire::test(CreateShipment::class)
            ->fillForm([
                'shipment_number' => 'INV-20261109-0900',
                'destinations' => [['company_id' => $c1->id], ['company_id' => $c2->id]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('shipments', ['shipment_number' => 'INV-20261109-0900', 'status' => 'draft']);
        $this->assertDatabaseCount('shipment_destinations', 2);
    }

        public function test_policy_lets_admin_and_staff_view_but_keeps_drivers_to_their_own(): void
    {
        $shipment = $this->fullShipment();
        $owner = $shipment->driver->user;

        $otherUser = $this->userWithRole('driver');
        Driver::create(['user_id' => $otherUser->id, 'driver_code' => 'DRV-OTHER']);

        $gate = fn (User $u) => \Illuminate\Support\Facades\Gate::forUser($u->fresh());

        $this->assertTrue($gate($this->userWithRole('admin'))->allows('view', $shipment));
        $this->assertTrue($gate($this->userWithRole('staff'))->allows('view', $shipment));
        $this->assertTrue($gate($owner)->allows('view', $shipment));
        $this->assertFalse($gate($otherUser)->allows('view', $shipment));
        $this->assertFalse($gate($this->userWithRole('admin'))->allows('operate', $shipment));
    }
}