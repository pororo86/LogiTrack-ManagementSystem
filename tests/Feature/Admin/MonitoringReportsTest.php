<?php

namespace Tests\Feature\Admin;

use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\LatestShipments;
use App\Filament\Widgets\MonitoringStats;
use App\Filament\Widgets\QuickInfo;
use App\Filament\Pages\Reports;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\FleetService;
use App\Services\ShipmentMetrics;
use App\Support\Period;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Cache::flush();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function driver(string $name, string $code, string $plate, string $status = 'on_delivery'): Driver
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole('driver');
        $vehicle = Vehicle::create([
            'vehicle_code' => 'V-'.$code, 'plate_number' => $plate, 'type' => 'Truk Engkel', 'status' => 'on_duty',
        ]);

        return Driver::create([
            'user_id' => $user->id, 'driver_code' => $code, 'vehicle_id' => $vehicle->id,
            'status' => $status, 'last_seen_at' => now(),
        ]);
    }

    private function shipment(Driver $d, string $status, array $extra = []): Shipment
    {
        static $n = 0;
        $n++;

        return Shipment::create($extra + [
            'shipment_number' => sprintf('INV-20261109-%04d', $n),
            'driver_id' => $d->id, 'vehicle_id' => $d->vehicle_id, 'status' => $status,
        ]);
    }

    private function locate(Driver $d, Shipment $s, float $lat = -6.1266, float $lng = 106.7984): void
    {
        DriverLocation::create([
            'driver_id' => $d->id, 'shipment_id' => $s->id, 'latitude' => $lat, 'longitude' => $lng,
            'accuracy' => 8, 'speed' => 10, 'recorded_at' => now(),
        ]);
    }

    // ------------------------------------------------------------ halaman

    public function test_admin_and_staff_can_open_dashboard_monitoring_and_reports(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $this->actingAs($this->userWithRole($role));

                        $this->get('/admin')
                ->assertOk()
                ->assertSee('Dashboard Monitoring')
                ->assertSee('Periode KPI')
                ->assertSee('App\Filament\Widgets\LatestShipments', false)   // widget lazy: yang tampil di HTML awal hanya kerangkanya
                ->assertSee('App\Filament\Widgets\FleetMapWidget', false);
            $this->get('/admin/monitoring')->assertOk()->assertSee('Monitoring Live Map');
            $this->get('/admin/reports')->assertOk()->assertSee('Laporan Operasional')->assertSee('Distribusi Status');
        }
    }

    public function test_driver_cannot_open_monitoring_pages(): void
    {
        $this->actingAs($this->userWithRole('driver'));

        $this->get('/admin/monitoring')->assertForbidden();
        $this->get('/admin/reports')->assertForbidden();
    }

    // ------------------------------------------------------------ periode dan metrik

    public function test_period_boundaries_and_fallback(): void
    {
        $p = Period::month('2026-11');

        $this->assertSame('2026-10-31 17:00:00', $p->start->format('Y-m-d H:i:s'));   // 1 Nov 00:00 WIB
        $this->assertSame('2026-11-30 16:59:59', $p->end->format('Y-m-d H:i:s'));     // 30 Nov 23:59:59 WIB
        $this->assertSame('November 2026', $p->label());
        $this->assertSame('Oktober 2026', $p->previous()->label());
        $this->assertSame('2025-12', Period::month('2026-01')->previous()->ym);

        $this->assertSame(now('Asia/Jakarta')->format('Y-m'), Period::month('bukan-bulan')->ym);
        $this->assertSame(now('Asia/Jakarta')->format('Y-m'), Period::month('2026-13')->ym);
    }

    public function test_metrics_classify_into_exclusive_groups(): void
    {
        $d = $this->driver('Budi', 'DRV-1', 'B 1 A');
        $this->shipment($d, 'completed');
        $this->shipment($d, 'cancelled');
        $this->shipment($d, 'in_transit', ['eta_at' => now()->addHour()]);
        $this->shipment($d, 'in_transit', ['eta_at' => now()->subHour()]);
        $this->shipment($d, 'assigned');
        $this->shipment($d, 'draft');

        $c = app(ShipmentMetrics::class)->forPeriod(Period::month());

        $this->assertSame(6, $c['total']);
        $this->assertSame(1, $c['success']);
        $this->assertSame(1, $c['failed']);
        $this->assertSame(1, $c['moving']);
        $this->assertSame(1, $c['late']);
        $this->assertSame(2, $c['waiting']);
        $this->assertSame(50.0, $c['success_rate']);
        $this->assertSame(4, app(ShipmentMetrics::class)->live()['total']);
    }

    public function test_delta_and_text(): void
    {
        $this->assertSame(['percent' => 12, 'text' => ''], ShipmentMetrics::delta(112, 100));
        $this->assertSame(-50, ShipmentMetrics::delta(5, 10)['percent']);
        $this->assertSame('Baru', ShipmentMetrics::deltaText(ShipmentMetrics::delta(3, 0)));
        $this->assertSame('Tetap', ShipmentMetrics::deltaText(ShipmentMetrics::delta(0, 0)));
        $this->assertSame('+12%', ShipmentMetrics::deltaText(ShipmentMetrics::delta(112, 100)));
        $this->assertSame('-50%', ShipmentMetrics::deltaText(ShipmentMetrics::delta(5, 10)));
    }

    // ------------------------------------------------------------ armada

    public function test_fleet_snapshot_classifies_drivers(): void
    {
        $moving = $this->driver('Budi', 'DRV-1', 'B 1 A');
        $late = $this->driver('Andi', 'DRV-2', 'B 2 A');
        $waiting = $this->driver('Candra', 'DRV-3', 'B 3 A');
        $done = $this->driver('Deni', 'DRV-4', 'B 4 A');
        $idle = $this->driver('Eko', 'DRV-5', 'B 5 A');
        $inactive = $this->driver('Fani', 'DRV-6', 'B 6 A', 'inactive');

        $s1 = $this->shipment($moving, 'in_transit', ['eta_at' => now()->addHour()]);
        $s2 = $this->shipment($late, 'in_transit', ['eta_at' => now()->subHour()]);
        $this->shipment($waiting, 'assigned');
        $this->shipment($done, 'completed', ['completed_at' => now()->subHours(2)]);
        $this->shipment($idle, 'draft');
        $this->shipment($inactive, 'in_transit');

        // Titik GPS sebelumnya untuk menguji urutan breadcrumb.
DriverLocation::create([
    'driver_id' => $moving->id,
    'shipment_id' => $s1->id,
    'latitude' => -6.1270,
    'longitude' => 106.7990,
    'accuracy' => 8,
    'speed' => 10,
    'recorded_at' => now()->subMinute(),
]);

// Titik GPS terbaru.
$this->locate($moving, $s1);
$this->locate($late, $s2, -6.13, 106.78);

        $items = collect(app(FleetService::class)->snapshot()['items'])->keyBy('name');

        $this->assertCount(4, $items);                      // Eko (draft) dan Fani (nonaktif) tidak tampil
        $this->assertSame('moving', $items['Budi']['state']);
        $this->assertEqualsWithDelta(-6.1266, $items['Budi']['lat'], 0.00001);
        $this->assertSame(36.0, $items['Budi']['speed_kmh']);
        $this->assertStringContainsString('WIB', $items['Budi']['eta']);
        $this->assertSame('late', $items['Andi']['state']);
        $this->assertSame('waiting', $items['Candra']['state']);
        $this->assertNull($items['Candra']['lat']);         // belum ada lokasi, tetap tampil di daftar
        $this->assertSame('done', $items['Deni']['state']);
        $this->assertFalse($items['Budi']['stale']);
        $this->assertCount(2, $items['Budi']['route_points']);

$this->assertEquals([
    'lat' => -6.1270,
    'lng' => 106.7990,
], array_intersect_key($items['Budi']['route_points'][0], [
    'lat' => true,
    'lng' => true,
]));

$this->assertEquals([
    'lat' => -6.1266,
    'lng' => 106.7984,
], array_intersect_key($items['Budi']['route_points'][1], [
    'lat' => true,
    'lng' => true,
]));
    }

    public function test_fleet_endpoint_is_protected(): void
    {
        $this->getJson('/monitoring/fleet.json')->assertForbidden();

        $this->actingAs($this->userWithRole('driver'));
        $this->getJson('/monitoring/fleet.json')->assertForbidden();

        $this->actingAs($this->userWithRole('staff'));
        $this->getJson('/monitoring/fleet.json')
            ->assertOk()
            ->assertJsonStructure(['generated_at', 'generated_at_label', 'items']);
    }

    // ------------------------------------------------------------ laporan

    public function test_reports_page_follows_selected_month(): void
    {
        $d = $this->driver('Budi', 'DRV-1', 'B 1 A');
        $s = $this->shipment($d, 'completed');
        $s->destinations()->create([
            'sequence' => 1, 'company_name' => 'PT Laporan Uji', 'latitude' => -6.1, 'longitude' => 106.8, 'validation_radius' => 150,
        ]);

        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(Reports::class)
            ->assertSee('PT Laporan Uji')
            ->assertSee('Distribusi Status')
            ->set('month', '2020-01')
            ->assertDontSee('PT Laporan Uji');
    }

    public function test_export_csv_contains_shipments_and_blocks_formula_injection(): void
    {
        $d = $this->driver('Budi', 'DRV-1', 'B 1 A');
        $s = $this->shipment($d, 'completed', ['start_time' => now()->subHour(), 'completed_at' => now()]);
        $s->destinations()->create([
            'sequence' => 1, 'company_name' => '=HYPERLINK("x")', 'latitude' => -6.1, 'longitude' => 106.8, 'validation_radius' => 150,
        ]);

        $month = now('Asia/Jakarta')->format('Y-m');

        $this->actingAs($this->userWithRole('staff'));
        $res = $this->get('/reports/export?month='.$month)->assertOk();

        $this->assertStringStartsWith('text/csv', $res->headers->get('content-type'));
        $csv = $res->streamedContent();
        $this->assertStringContainsString('No. Pengiriman', $csv);
        $this->assertStringContainsString($s->shipment_number, $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);   // rumus dinetralkan
        $this->assertStringContainsString('60', $csv);            // durasi menit
    }

    public function test_export_requires_permission(): void
    {
        $this->get('/reports/export')->assertForbidden();

        $this->actingAs($this->userWithRole('driver'));
        $this->get('/reports/export')->assertForbidden();
    }

        public function test_dashboard_widgets_render_their_content(): void
    {
        $d = $this->driver('Budi', 'DRV-1', 'B 1 A');
        $s = $this->shipment($d, 'in_transit', ['eta_at' => now()->subHour()]);
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(LatestShipments::class)
            ->assertSee('Daftar Pengiriman Terbaru')
            ->assertSee($s->shipment_number)
            ->assertSee('Terlambat');

        Livewire::test(DashboardStats::class)
            ->assertSee('Total Pengiriman')
            ->assertSee('Dalam Perjalanan');

        Livewire::test(QuickInfo::class)
            ->assertSee('Total Driver')
            ->assertSee('Total Perusahaan Tujuan');

        Livewire::test(MonitoringStats::class)
            ->assertSee('Kendaraan Aktif');
    }
}