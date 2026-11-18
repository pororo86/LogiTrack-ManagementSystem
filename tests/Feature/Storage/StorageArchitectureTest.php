<?php

namespace Tests\Feature\Storage;

use App\Jobs\GenerateShipmentReport;
use App\Models\Driver;
use App\Models\ReportExport;
use App\Models\Shipment;
use App\Models\ShipmentValidation;
use App\Models\User;
use App\Models\ValidationPhoto;
use App\Services\ReportExportService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private ShipmentValidation $validation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
        Storage::fake('shared');
        config(['logitrack.photo.disk' => 'shared', 'logitrack.report.disk' => 'shared']);

        $user = $this->userWithRole('driver');
        $driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-S']);
        $shipment = Shipment::create([
            'shipment_number' => 'INV-20261112-0001', 'driver_id' => $driver->id, 'status' => 'in_transit',
        ]);

        $this->validation = ShipmentValidation::create([
            'shipment_id' => $shipment->id, 'driver_id' => $driver->id, 'validation_type' => 'arrived',
            'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 8, 'gps_valid' => true,
            'captured_at' => now(), 'received_at' => now(),
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function photoOn(string $disk, string $name, bool $withThumb = false, bool $thumbFile = true): ValidationPhoto
    {
        $path = "validations/2026/11/1/{$name}.jpg";
        Storage::disk($disk)->put($path, "ORIGINAL-{$name}");

        $thumb = null;
        if ($withThumb) {
            $thumb = "validations/2026/11/1/thumb_{$name}.jpg";
            if ($thumbFile) {
                Storage::disk($disk)->put($thumb, "THUMB-{$name}");
            }
        }

        return ValidationPhoto::create([
            'validation_id' => $this->validation->id, 'disk' => $disk, 'file_path' => $path,
            'mime_type' => 'image/jpeg', 'file_size' => strlen("ORIGINAL-{$name}"),
            'thumbnail_path' => $thumb, 'processed_at' => $withThumb ? now() : null,
        ]);
    }

    private function migrate(array $options = [])
    {
        return $this->artisan('logitrack:storage-migrate', array_merge(['--from' => 'local', '--to' => 'shared'], $options));
    }

    // ------------------------------------------------------------ storage-check

    public function test_check_passes_on_working_disks(): void
    {
        $this->artisan('logitrack:storage-check')
            ->expectsOutputToContain('berhasil')
            ->assertExitCode(0);
    }

    public function test_check_fails_for_a_disk_missing_from_the_configuration(): void
    {
        config(['logitrack.photo.disk' => 'tidak-ada']);

        $this->artisan('logitrack:storage-check')
            ->expectsOutputToContain('tidak ada di config')
            ->assertExitCode(1);
    }

    public function test_check_warns_about_a_per_instance_disk_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['logitrack.photo.disk' => 'local', 'logitrack.report.disk' => 'local']);

        $this->artisan('logitrack:storage-check')
            ->expectsOutputToContain('bersifat lokal per instance')
            ->assertExitCode(0);
    }

    public function test_check_reports_rows_pointing_to_an_unconfigured_disk(): void
    {
        ValidationPhoto::create([
            'validation_id' => $this->validation->id, 'disk' => 'hilang',
            'file_path' => 'x.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 1,
        ]);

        $this->artisan('logitrack:storage-check')
            ->expectsOutputToContain('hilang')
            ->assertExitCode(1);
    }

    // ------------------------------------------------------------ storage-migrate

    public function test_photos_and_thumbnails_are_copied_and_rows_switch_disk(): void
    {
        $plain = $this->photoOn('local', 'a');
        $withThumb = $this->photoOn('local', 'b', withThumb: true);

        $this->migrate()->assertExitCode(0);

        foreach ([$plain, $withThumb] as $photo) {
            $this->assertSame('shared', $photo->fresh()->disk);
            Storage::disk('shared')->assertExists($photo->file_path);
            Storage::disk('local')->assertExists($photo->file_path); // asal dibiarkan secara bawaan
        }

        $this->assertSame('ORIGINAL-a', Storage::disk('shared')->get($plain->file_path));
        $this->assertSame('THUMB-b', Storage::disk('shared')->get($withThumb->thumbnail_path));
    }

    public function test_dry_run_changes_nothing(): void
    {
        $photo = $this->photoOn('local', 'a');

        $this->migrate(['--dry-run' => true])->assertExitCode(0);

        $this->assertSame('local', $photo->fresh()->disk);
        Storage::disk('shared')->assertMissing($photo->file_path);
    }

    public function test_running_twice_is_safe(): void
    {
        $photo = $this->photoOn('local', 'a', withThumb: true);

        $this->migrate()->assertExitCode(0);
        $this->migrate()->assertExitCode(0);

        $this->assertSame('shared', $photo->fresh()->disk);
        $this->assertSame('ORIGINAL-a', Storage::disk('shared')->get($photo->file_path));
    }

    public function test_delete_source_removes_the_old_files_after_the_switch(): void
    {
        $photo = $this->photoOn('local', 'a', withThumb: true);

        $this->migrate(['--delete-source' => true])->assertExitCode(0);

        Storage::disk('local')->assertMissing($photo->file_path);
        Storage::disk('local')->assertMissing($photo->thumbnail_path);
        Storage::disk('shared')->assertExists($photo->file_path);
        Storage::disk('shared')->assertExists($photo->thumbnail_path);
    }

    public function test_a_missing_source_file_keeps_its_row_in_place_and_fails_the_run(): void
    {
        $good = $this->photoOn('local', 'a');
        $bad = $this->photoOn('local', 'b');
        Storage::disk('local')->delete($bad->file_path);

        $this->migrate()->assertExitCode(1);

        $this->assertSame('shared', $good->fresh()->disk);
        $this->assertSame('local', $bad->fresh()->disk); // tetap di tempat asalnya
    }

    public function test_a_missing_thumbnail_is_dropped_but_the_photo_still_moves(): void
    {
        $photo = $this->photoOn('local', 'c', withThumb: true, thumbFile: false);

        $this->migrate()->assertExitCode(0);

        $fresh = $photo->fresh();
        $this->assertSame('shared', $fresh->disk);
        $this->assertNull($fresh->thumbnail_path);
        $this->assertNull($fresh->processed_at);
        Storage::disk('shared')->assertExists($photo->file_path);
    }

    public function test_an_identical_copy_from_an_interrupted_run_is_reused(): void
    {
        $photo = $this->photoOn('local', 'd');
        Storage::disk('shared')->put($photo->file_path, 'ORIGINAL-d');

        $this->migrate()->assertExitCode(0);

        $this->assertSame('shared', $photo->fresh()->disk);
    }

    public function test_a_corrupt_partial_copy_is_overwritten(): void
    {
        $photo = $this->photoOn('local', 'e');
        Storage::disk('shared')->put($photo->file_path, 'rusak'); // ukuran berbeda

        $this->migrate()->assertExitCode(0);

        $this->assertSame('ORIGINAL-e', Storage::disk('shared')->get($photo->file_path));
    }

    public function test_it_refuses_same_unknown_and_invalid_arguments(): void
    {
        $this->artisan('logitrack:storage-migrate', ['--from' => 'local', '--to' => 'local'])->assertExitCode(1);

        $this->artisan('logitrack:storage-migrate', ['--from' => 'local', '--to' => 'tidak-ada'])
            ->expectsOutputToContain('tidak ada di config')
            ->assertExitCode(1);

        $this->artisan('logitrack:storage-migrate', ['--from' => 'local', '--to' => 'shared', '--only' => 'aneh'])
            ->assertExitCode(1);

        $this->artisan('logitrack:storage-migrate')->assertExitCode(1);
    }

    public function test_reports_move_and_unfinished_requests_follow_the_target_disk(): void
    {
        $admin = $this->userWithRole('admin');
        Storage::disk('local')->put('reports/2026/11/x.csv', "a,b\n");

        $done = ReportExport::create([
            'user_id' => $admin->id, 'month' => '2026-11', 'status' => 'done',
            'disk' => 'local', 'file_path' => 'reports/2026/11/x.csv', 'row_count' => 1,
        ]);
        $pending = ReportExport::create([
            'user_id' => $admin->id, 'month' => '2026-10', 'status' => 'pending', 'disk' => 'local',
        ]);
        $photo = $this->photoOn('local', 'p');

        $this->migrate(['--only' => 'reports'])->assertExitCode(0);

        $this->assertSame('shared', $done->fresh()->disk);
        Storage::disk('shared')->assertExists('reports/2026/11/x.csv');
        $this->assertSame('shared', $pending->fresh()->disk);
        $this->assertSame('local', $photo->fresh()->disk); // --only=reports tidak menyentuh foto
    }

    public function test_admin_can_still_view_a_migrated_photo(): void
    {
        $photo = $this->photoOn('local', 'f');
        $admin = $this->userWithRole('admin');

        $this->migrate()->assertExitCode(0);

        $this->actingAs($admin)
            ->get(route('media.validation-photo', $photo))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    // ------------------------------------------------------------ reports-prune dan permintaan macet

    public function test_reports_prune_removes_old_exports_and_their_files(): void
    {
        $admin = $this->userWithRole('admin');
        Storage::disk('shared')->put('reports/old.csv', 'x');
        Storage::disk('shared')->put('reports/new.csv', 'y');

        $old = ReportExport::create([
            'user_id' => $admin->id, 'month' => '2026-09', 'status' => 'done',
            'disk' => 'shared', 'file_path' => 'reports/old.csv',
        ]);
        $old->forceFill(['created_at' => now()->subDays(30)])->save();

        $new = ReportExport::create([
            'user_id' => $admin->id, 'month' => '2026-11', 'status' => 'done',
            'disk' => 'shared', 'file_path' => 'reports/new.csv',
        ]);

        $this->artisan('logitrack:reports-prune', ['--days' => 14])->assertExitCode(0);

        $this->assertNull(ReportExport::find($old->id));
        Storage::disk('shared')->assertMissing('reports/old.csv');
        $this->assertNotNull(ReportExport::find($new->id));
        Storage::disk('shared')->assertExists('reports/new.csv');
    }

    public function test_a_stale_running_report_request_does_not_block_a_new_one(): void
    {
        Queue::fake();
        $admin = $this->userWithRole('admin');

        $stale = ReportExport::create([
            'user_id' => $admin->id, 'month' => '2026-11', 'status' => 'processing', 'disk' => 'shared',
        ]);
        $stale->forceFill(['created_at' => now()->subHours(2)])->save();

        $fresh = app(ReportExportService::class)->request($admin, '2026-11');

        $this->assertNotSame($stale->id, $fresh->id);
        Queue::assertPushed(GenerateShipmentReport::class);
    }
}