<?php

namespace Tests\Feature\Queue;

use App\Jobs\GenerateShipmentReport;
use App\Jobs\ProcessShipmentPhoto;
use App\Jobs\QueueSmokeJob;
use App\Jobs\SendShipmentNotification;
use App\Models\Driver;
use App\Models\ReportExport;
use App\Models\Shipment;
use App\Models\ShipmentValidation;
use App\Models\User;
use App\Models\ValidationPhoto;
use App\Services\AppSettings;
use App\Services\ReportExportService;
use App\Services\ShipmentReportExporter;
use App\Support\Background;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class BackgroundJobsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
        config([
            'logitrack.photo.disk' => 'local',
            'logitrack.report.disk' => 'local',
            'logitrack.gps.max_age_seconds' => 900,
            'logitrack.gps.max_accuracy' => 100,
        ]);
    }

    // ------------------------------------------------------------ pembantu

    private function userWithRole(string $role, array $attrs = []): User
    {
        $user = User::factory()->create($attrs);
        $user->assignRole($role);

        return $user;
    }

    /** @return array{0: Driver, 1: Shipment} */
    private function driverWithShipment(string $status = 'assigned', bool $act = true): array
    {
        $user = $this->userWithRole('driver');
        $driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-'.$user->id]);
        $shipment = Shipment::create([
            'shipment_number' => 'INV-20261110-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
            'driver_id' => $driver->id,
            'status' => $status,
        ]);

        if ($act) {
            Sanctum::actingAs($user, ['driver']);
        }

        return [$driver, $shipment];
    }

    private function destination(Shipment $shipment, float $lat = -6.1266, float $lng = 106.7984): void
    {
        $shipment->destinations()->create([
            'sequence' => 1, 'company_name' => 'PT Uji',
            'latitude' => $lat, 'longitude' => $lng, 'validation_radius' => 150,
        ]);
    }

    private function jpeg(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);

    ob_start();

    imagejpeg($image, null, 90);

    $content = ob_get_clean();

    imagedestroy($image);

    return $content;
}

    private function photoRecord(Shipment $shipment, Driver $driver, string $content): ValidationPhoto
    {
        $validation = ShipmentValidation::create([
            'shipment_id' => $shipment->id, 'driver_id' => $driver->id, 'validation_type' => 'ready_to_ship',
            'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 8, 'gps_valid' => true,
            'captured_at' => now(), 'received_at' => now(),
        ]);

        Storage::disk('local')->put('validations/test/original.jpg', $content);

        return ValidationPhoto::create([
            'validation_id' => $validation->id, 'disk' => 'local',
            'file_path' => 'validations/test/original.jpg', 'mime_type' => 'image/jpeg',
            'file_size' => strlen($content),
        ]);
    }

    private function postValidation(Shipment $shipment, string $type, float $lat, float $lng)
    {
        return $this->post("/api/shipments/{$shipment->id}/validations", [
            'validation_type' => $type,
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy' => 8,
            'captured_at' => now()->toIso8601String(),
            'photo' => UploadedFile::fake()->image('p.jpg', 800, 600),
        ], ['Accept' => 'application/json']);
    }

    // ------------------------------------------------------------ foto

    public function test_photo_job_creates_a_small_thumbnail_and_is_idempotent(): void
    {
        [$driver, $shipment] = $this->driverWithShipment(act: false);
        $photo = $this->photoRecord($shipment, $driver, $this->jpeg(1280, 960));

        (new ProcessShipmentPhoto($photo))->handle();

        $photo->refresh();
        $this->assertNotNull($photo->processed_at);
        $this->assertSame('validations/test/thumb_original.jpg', $photo->thumbnail_path);
        Storage::disk('local')->assertExists($photo->thumbnail_path);

        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($photo->thumbnail_path));
        $this->assertSame(480, max($w, $h));
        $this->assertSame(360, min($w, $h)); // 1280x960 menjadi 480x360

        $processedAt = $photo->processed_at;
        (new ProcessShipmentPhoto($photo))->handle();

        $this->assertEquals($processedAt, $photo->fresh()->processed_at);
        $this->assertCount(2, Storage::disk('local')->allFiles('validations')); // asli + thumbnail
    }

    public function test_photo_job_fails_for_a_corrupt_file(): void
    {
        [$driver, $shipment] = $this->driverWithShipment(act: false);
        $photo = $this->photoRecord($shipment, $driver, 'ini bukan gambar sama sekali');

        $this->expectException(RuntimeException::class);

        (new ProcessShipmentPhoto($photo))->handle();
    }

    public function test_validation_queues_photo_processing_and_still_succeeds(): void
    {
        Queue::fake();
        [, $shipment] = $this->driverWithShipment('assigned');

        $this->postValidation($shipment, 'ready_to_ship', -6.2, 106.8)->assertCreated();

        Queue::assertPushed(ProcessShipmentPhoto::class, 1);
        Queue::assertNotPushed(SendShipmentNotification::class);
        $this->assertNull(ValidationPhoto::firstOrFail()->thumbnail_path); // belum ada worker
    }

    // ------------------------------------------------------------ notifikasi

    public function test_arrival_and_completion_queue_notifications_once(): void
    {
        Queue::fake();
        [, $shipment] = $this->driverWithShipment('in_transit');
        $this->destination($shipment);

        $this->postValidation($shipment, 'arrived', -6.1265, 106.7984)->assertCreated();

        Queue::assertPushed(
            SendShipmentNotification::class,
            fn ($job) => $job->event === 'arrived' && $job->context['destination'] === 'PT Uji'
        );

        $shipment->update(['status' => 'unloaded']);
        $shipment->destinations()->update(['status' => 'completed']);

        $this->postJson("/api/shipments/{$shipment->id}/complete")->assertOk();
        $this->postJson("/api/shipments/{$shipment->id}/complete")->assertOk(); // ulang: tidak memicu lagi

        Queue::assertPushed(SendShipmentNotification::class, fn ($job) => $job->event === 'completed');
        Queue::assertPushed(SendShipmentNotification::class, 2); // arrived + completed
    }

    public function test_claim_queues_an_assigned_notification_only_once(): void
    {
        Queue::fake();

        $user = $this->userWithRole('driver');
        Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-CL']);
        Sanctum::actingAs($user, ['driver']);

        $draft = Shipment::create(['shipment_number' => 'INV-20261110-0900', 'status' => 'draft']);
        $this->destination($draft);

        $this->postJson('/api/shipments/claim', ['shipment_number' => 'INV-20261110-0900'])->assertOk();
        $this->postJson('/api/shipments/claim', ['shipment_number' => 'INV-20261110-0900'])->assertOk();

        Queue::assertPushed(SendShipmentNotification::class, 1);
        Queue::assertPushed(SendShipmentNotification::class, fn ($job) => $job->event === 'assigned');
    }

    public function test_notifications_follow_the_settings_toggle(): void
    {
        Queue::fake();
        AppSettings::setMany(['notify.status_changed' => false]);

        $user = $this->userWithRole('driver');
        Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-OFF']);
        Sanctum::actingAs($user, ['driver']);

        $draft = Shipment::create(['shipment_number' => 'INV-20261110-0901', 'status' => 'draft']);
        $this->destination($draft);

        $this->postJson('/api/shipments/claim', ['shipment_number' => 'INV-20261110-0901'])->assertOk();

        Queue::assertNothingPushed();
    }

    public function test_notification_job_reaches_active_admins_and_staff_only(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');
        $inactive = $this->userWithRole('staff', ['is_active' => false]);
        [$driver, $shipment] = $this->driverWithShipment(act: false);

        (new SendShipmentNotification('assigned', $shipment->id))->handle();

        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame(1, $staff->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $driver->user->notifications()->count());
        $this->assertSame('Pengiriman diambil driver', $admin->notifications()->first()->data['title']);

        (new SendShipmentNotification('kejadian-tidak-dikenal', $shipment->id))->handle();
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_background_dispatch_never_throws(): void
    {
        $this->assertTrue(Background::dispatch('ok', fn () => null));
        $this->assertFalse(Background::dispatch('rusak', function () {
            throw new RuntimeException('antrean mati');
        }));
    }

    // ------------------------------------------------------------ laporan

    public function test_report_job_writes_csv_and_notifies_the_requester(): void
    {
        $admin = $this->userWithRole('admin');
        [, $shipment] = $this->driverWithShipment('completed', act: false);
        $shipment->update(['start_time' => now()->subHour(), 'completed_at' => now()]);

        $export = ReportExport::create([
            'user_id' => $admin->id, 'month' => now('Asia/Jakarta')->format('Y-m'),
            'status' => 'pending', 'disk' => 'local',
        ]);

        (new GenerateShipmentReport($export))->handle(app(ShipmentReportExporter::class));

        $export->refresh();
        $this->assertSame('done', $export->status);
        $this->assertSame(1, $export->row_count);
        Storage::disk('local')->assertExists($export->file_path);

        $csv = Storage::disk('local')->get($export->file_path);
        $this->assertStringContainsString('No. Pengiriman', $csv);
        $this->assertStringContainsString($shipment->shipment_number, $csv);
        $this->assertSame('Laporan siap diunduh', $admin->notifications()->first()->data['title']);

        // Dijalankan ulang: tidak membuat berkas kedua.
        (new GenerateShipmentReport($export))->handle(app(ShipmentReportExporter::class));
        $this->assertCount(1, Storage::disk('local')->allFiles('reports'));
    }

    public function test_report_job_failure_is_recorded_and_the_requester_is_told(): void
    {
        $admin = $this->userWithRole('admin');
        $export = ReportExport::create([
            'user_id' => $admin->id, 'month' => '2026-11', 'status' => 'processing', 'disk' => 'local',
        ]);

        (new GenerateShipmentReport($export))->failed(new RuntimeException('disk penuh'));

        $export->refresh();
        $this->assertSame('failed', $export->status);
        $this->assertSame('disk penuh', $export->error);
        $this->assertSame('Laporan gagal dibuat', $admin->notifications()->first()->data['title']);
    }

    public function test_report_request_reuses_a_running_request(): void
    {
        Queue::fake();
        $admin = $this->userWithRole('admin');
        $service = app(ReportExportService::class);

        $first = $service->request($admin, '2026-11');
        $second = $service->request($admin, '2026-11');
        $other = $service->request($admin, '2026-10');

        $this->assertSame($first->id, $second->id);
        $this->assertNotSame($first->id, $other->id);
        $this->assertSame('pending', $first->status);
        Queue::assertPushed(GenerateShipmentReport::class, 2);
    }

    public function test_report_download_is_limited_to_the_owner(): void
    {
        $owner = $this->userWithRole('admin');
        $other = $this->userWithRole('admin');
        Storage::disk('local')->put('reports/x.csv', "\xEF\xBB\xBFNo. Pengiriman\n");

        $export = ReportExport::create([
            'user_id' => $owner->id, 'month' => '2026-11', 'status' => 'done',
            'disk' => 'local', 'file_path' => 'reports/x.csv',
        ]);
        $url = route('reports.exports.download', $export);

        $this->get($url)->assertForbidden(); // tamu

        $this->actingAs($other);
        $this->get($url)->assertForbidden(); // bukan pemintanya

        $this->actingAs($owner);
        $response = $this->get($url)->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));

        Storage::disk('local')->delete('reports/x.csv');
        $this->get($url)->assertNotFound();
    }

    // ------------------------------------------------------------ worker dan failed jobs

    public function test_smoke_command_dispatches_jobs(): void
    {
        Queue::fake();

        $this->artisan('logitrack:queue-test --count=3')->assertExitCode(0);

        Queue::assertPushed(QueueSmokeJob::class, 3);
    }

    public function test_failed_job_lands_in_failed_jobs_and_can_be_retried(): void
    {
        QueueSmokeJob::dispatch(true, 1)->onConnection('database');
        $this->assertSame(1, DB::table('jobs')->count());

        $work = ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--sleep' => 0];

        Artisan::call('queue:work', $work);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());

        Artisan::call('queue:retry', ['id' => ['all']]);

        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->count());

        Artisan::call('queue:work', $work); // gagal lagi, karena memang disengaja

        $this->assertSame(1, DB::table('failed_jobs')->count());
    }
}