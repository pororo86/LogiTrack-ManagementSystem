<?php

namespace Tests\Feature\Infra;

use App\Console\Commands\LocationsPrune;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationsPruneTest extends TestCase
{
    use RefreshDatabase;

    private Driver $driver;

    private Shipment $shipment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole('driver');
        $this->driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-A']);
        $this->shipment = Shipment::create([
            'shipment_number' => 'INV-20261112-0001', 'driver_id' => $this->driver->id, 'status' => 'in_transit',
        ]);
    }

    private function point(int $daysAgo): DriverLocation
    {
        return DriverLocation::create([
            'driver_id' => $this->driver->id, 'shipment_id' => $this->shipment->id,
            'latitude' => -6.12, 'longitude' => 106.79, 'accuracy' => 8,
            'recorded_at' => now()->subDays($daysAgo),
        ]);
    }

    public function test_only_points_older_than_the_limit_are_removed(): void
    {
        $old = $this->point(91);
        $edge = $this->point(89);
        $new = $this->point(1);

        $this->artisan('logitrack:locations-prune', ['--days' => 90])
            ->expectsOutputToContain('1 titik')
            ->assertExitCode(0);

        $this->assertNull(DriverLocation::find($old->id));
        $this->assertNotNull(DriverLocation::find($edge->id));
        $this->assertNotNull(DriverLocation::find($new->id));
    }

    public function test_dry_run_deletes_nothing_and_reports_the_count(): void
    {
        $this->point(120);
        $this->point(100);

        $this->artisan('logitrack:locations-prune', ['--days' => 90, '--dry-run' => true])
            ->expectsOutputToContain('2 titik')
            ->assertExitCode(0);

        $this->assertSame(2, DriverLocation::count());
    }

    public function test_the_configured_retention_is_used_when_no_option_is_given(): void
    {
        config(['logitrack.retention.locations_days' => 30]);

        $old = $this->point(40);
        $kept = $this->point(20);

        $this->artisan('logitrack:locations-prune')->assertExitCode(0);

        $this->assertNull(DriverLocation::find($old->id));
        $this->assertNotNull(DriverLocation::find($kept->id));
    }

    public function test_a_retention_shorter_than_seven_days_is_refused(): void
    {
        $point = $this->point(40);

        $this->artisan('logitrack:locations-prune', ['--days' => 3])->assertExitCode(1);

        $this->assertNotNull(DriverLocation::find($point->id));
    }

    public function test_more_rows_than_one_batch_are_all_removed(): void
    {
        $total = LocationsPrune::BATCH + 200;
        $old = now()->subDays(200)->toDateTimeString();

        $rows = [];
        for ($i = 0; $i < $total; $i++) {
            $rows[] = [
                'driver_id' => $this->driver->id, 'shipment_id' => $this->shipment->id,
                'latitude' => -6.12, 'longitude' => 106.79, 'accuracy' => 8,
                'recorded_at' => $old, 'created_at' => $old, 
            ];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DriverLocation::insert($chunk);
        }
        $keep = $this->point(1);

        $this->artisan('logitrack:locations-prune', ['--days' => 90])->assertExitCode(0);

        $this->assertSame(1, DriverLocation::count());
        $this->assertNotNull(DriverLocation::find($keep->id));
    }
}