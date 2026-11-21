<?php

namespace Tests\Feature\Security;

use App\Logging\RedactSensitive;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\User;
use App\Models\ValidationPhoto;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
        config([
            'logitrack.photo.disk' => 'local',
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

    private function driverShipment(bool $authenticate = true): Shipment
    {
        $user = $this->userWithRole('driver');
        $driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-'.$user->id]);
        $shipment = Shipment::create([
            'shipment_number' => 'INV-20261112-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
            'driver_id' => $driver->id,
            'status' => 'assigned',
        ]);

        if ($authenticate) {
            Sanctum::actingAs($user, ['driver']);
        }

        return $shipment;
    }

    /** Validasi "ready_to_ship" (tanpa geofence). */
    private function upload(Shipment $shipment, array $extra = []): TestResponse
    {
        return $this->post("/api/shipments/{$shipment->id}/validations", array_merge([
            'validation_type' => 'ready_to_ship',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'accuracy' => 8,
            'captured_at' => now()->toIso8601String(),
            'photo' => UploadedFile::fake()->image('p.jpg', 800, 600),
        ], $extra), ['Accept' => 'application/json']);
    }

    private function assertDenied(TestResponse $response, string $what): void
    {
        $this->assertContains(
            $response->getStatusCode(),
            [403, 404],
            "{$what} seharusnya ditolak (403/404), tetapi menjawab {$response->getStatusCode()}."
        );
    }

    /** @return \Illuminate\Routing\Route[] */
    private function apiRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn ($route) => str_starts_with($route->uri(), 'api/')
        ));
    }

    // ------------------------------------------------------------ audit rute

    public function test_every_api_route_requires_authentication_except_the_allowlist(): void
    {
        $public = ['api/login', 'api/ping'];
        $routes = $this->apiRoutes();

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            if (in_array($route->uri(), $public, true)) {
                continue;
            }

            $this->assertContains(
                'auth:sanctum',
                $route->gatherMiddleware(),
                sprintf('Rute %s /%s tidak dilindungi auth:sanctum', $route->methods()[0], $route->uri())
            );
        }
    }

    public function test_every_driver_api_route_requires_the_driver_ability(): void
    {
        $account = ['api/login', 'api/ping', 'api/me', 'api/logout'];

        foreach ($this->apiRoutes() as $route) {
            if (in_array($route->uri(), $account, true)) {
                continue;
            }

            $this->assertContains(
                'abilities:driver',
                $route->gatherMiddleware(),
                sprintf('Rute %s /%s tidak mewajibkan ability driver', $route->methods()[0], $route->uri())
            );
        }
    }

    public function test_custom_admin_endpoints_reject_guests(): void
    {
        $this->assertContains($this->getJson('/monitoring/fleet.json')->getStatusCode(), [302, 401, 403]);
        $this->assertContains($this->get('/reports/export')->getStatusCode(), [302, 401, 403]);
    }

    // ------------------------------------------------------------ CORS

   private function preflight(string $origin): TestResponse
{
    return $this->call('OPTIONS', '/api/login', [], [], [], [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type',
    ]);
}

    public function test_cors_allows_only_configured_origins(): void
{
    config([
        'cors.allowed_origins' => ['https://admin.example.com'],
        'cors.allowed_origins_patterns' => [],
    ]);

    $this->preflight('https://admin.example.com')
        ->assertHeader(
            'Access-Control-Allow-Origin',
            'https://admin.example.com'
        );

    $this->preflight('https://jahat.example.net')
        ->assertHeader(
            'Access-Control-Allow-Origin',
            'https://admin.example.com'
        );
}

    public function test_cors_localhost_pattern_matches_any_port_but_not_lookalikes(): void
    {
        config([
            'cors.allowed_origins' => [],
            'cors.allowed_origins_patterns' => ['#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#'],
        ]);

        $this->preflight('http://localhost:54321')->assertHeader('Access-Control-Allow-Origin', 'http://localhost:54321');
        $this->preflight('http://127.0.0.1:8000')->assertHeader('Access-Control-Allow-Origin', 'http://127.0.0.1:8000');
        $this->preflight('http://localhost.jahat.com')->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    // ------------------------------------------------------------ pembatas laju

    public function test_login_is_limited_per_email_and_ip(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/login', ['email' => 'x@t.test', 'password' => 'salah'])->assertStatus(422);
        }

        $this->postJson('/api/login', ['email' => 'x@t.test', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_login_is_limited_per_ip_across_many_emails(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->postJson('/api/login', ['email' => "orang{$i}@t.test", 'password' => 'salah'])->assertStatus(422);
        }

        $this->postJson('/api/login', ['email' => 'orang21@t.test', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_photo_uploads_have_their_own_rate_limit(): void
    {
        $shipment = $this->driverShipment();

        for ($i = 1; $i <= 40; $i++) {
            $this->postJson("/api/shipments/{$shipment->id}/validations", [])->assertStatus(422);
        }

        $this->postJson("/api/shipments/{$shipment->id}/validations", [])->assertStatus(429);
    }

    // ------------------------------------------------------------ mass assignment dan data tersembunyi

    public function test_no_model_disables_mass_assignment_protection(): void
    {
        $files = glob(app_path('Models/*.php')) ?: [];
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $code = (string) file_get_contents($file);

            $this->assertDoesNotMatchRegularExpression(
                '/\$guarded\s*=\s*\[\s*\]/',
                $code,
                basename($file).' mematikan perlindungan mass assignment ($guarded = [])'
            );

            $this->assertTrue(
                str_contains($code, '$fillable') || str_contains($code, '#[Fillable'),
                basename($file).' tidak mendefinisikan daftar kolom yang boleh diisi ($fillable)'
            );
        }
    }

    public function test_user_serialization_never_exposes_credentials(): void
    {
        $array = User::factory()->make()->toArray();

        $this->assertArrayNotHasKey('password', $array);
        $this->assertArrayNotHasKey('remember_token', $array);
    }

    // ------------------------------------------------------------ unggah foto

    public function test_a_non_image_disguised_as_jpg_is_rejected(): void
    {
        $shipment = $this->driverShipment();
        $fake = UploadedFile::fake()->createWithContent('foto.jpg', "<?php echo 'hack'; ?>");

        $this->upload($shipment, ['photo' => $fake])
            ->assertStatus(422)
            ->assertJsonPath('errors.reason', 'photo_invalid');

        $this->assertDatabaseCount('shipment_validations', 0);
        $this->assertDatabaseCount('validation_photos', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_jpeg_with_appended_code_is_stored_inertly_under_a_generated_name(): void
    {
        $shipment = $this->driverShipment();
        $image = UploadedFile::fake()->image('a.jpg', 120, 90);

$real = (string) file_get_contents($image->getRealPath());

$this->assertNotEmpty($real, 'File JPEG pengujian gagal dibuat.');
        $polyglot = UploadedFile::fake()->createWithContent(
            'bukti-asli-klien.jpg',
            $real."\n<?php echo 'x'; ?>"
        );

        $this->upload($shipment, ['photo' => $polyglot])->assertCreated();

        $photo = ValidationPhoto::firstOrFail();

        // Nama dibuat server (UUID), nama dari klien tidak pernah dipakai di jalur penyimpanan.
        $this->assertMatchesRegularExpression('#^validations/\d{4}/\d{2}/\d+/[0-9a-f\-]{36}\.jpg$#', $photo->file_path);
        $this->assertStringNotContainsString('bukti-asli-klien', $photo->file_path);
        $this->assertStringNotContainsString('..', $photo->file_path);
        $this->assertTrue(
    Storage::disk('local')->exists($photo->file_path),
    'File foto seharusnya tersimpan pada disk local.'
);

        // Hanya dilayani lewat rute berotorisasi, dengan tipe tetap dan tanpa tebakan tipe oleh browser.
        $admin = $this->userWithRole('admin');
        $response = $this->actingAs($admin, 'web')->get(route('media.validation-photo', $photo))->assertOk();

        $this->assertStringStartsWith('image/jpeg', (string) $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_an_oversized_photo_is_rejected(): void
    {
        $shipment = $this->driverShipment();   // batas foto: PHOTO_MAX_KB (bawaan 2048 KB)

        $this->upload($shipment, ['photo' => UploadedFile::fake()->image('besar.jpg', 800, 600)->size(5000)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');

        $this->assertDatabaseCount('validation_photos', 0);
    }

    // ------------------------------------------------------------ kepemilikan data (IDOR)

    public function test_a_driver_cannot_touch_another_drivers_shipment(): void
    {
        $victim = $this->driverShipment(authenticate: false);
        $victim->update(['status' => 'unloaded']);   // tahap di mana "complete" akan berhasil bila tidak dijaga

        $attacker = $this->userWithRole('driver');
        Driver::create(['user_id' => $attacker->id, 'driver_code' => 'DRV-ATTACKER']);
        Sanctum::actingAs($attacker, ['driver']);

        $this->assertDenied($this->getJson("/api/shipments/{$victim->id}"), 'Membaca pengiriman orang lain');
        $this->assertDenied($this->getJson("/api/shipments/{$victim->id}/locations"), 'Membaca jejak lokasi orang lain');
        $this->assertDenied($this->postJson("/api/shipments/{$victim->id}/start"), 'Memulai pengiriman orang lain');
        $this->assertDenied($this->postJson("/api/shipments/{$victim->id}/complete"), 'Menyelesaikan pengiriman orang lain');
        $this->assertDenied($this->upload($victim), 'Mengunggah bukti ke pengiriman orang lain');
        $this->assertDenied(
            $this->postJson("/api/shipments/{$victim->id}/locations", [
                'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 8,
                'recorded_at' => now()->toIso8601String(),
            ]),
            'Mengirim lokasi untuk pengiriman orang lain'
        );

        $this->assertSame('unloaded', $victim->fresh()->status->value);   // tidak berubah
        $this->assertDatabaseCount('shipment_validations', 0);
        $this->assertDatabaseCount('driver_locations', 0);
    }

    public function test_a_token_without_the_driver_ability_is_rejected(): void
    {
        $user = $this->userWithRole('driver');
        Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-X']);
        Sanctum::actingAs($user, ['hanya-baca']);

        $this->getJson('/api/shipments')->assertForbidden();
        $this->getJson('/api/vehicles')->assertForbidden();
        $this->getJson('/api/reports/summary')->assertForbidden();
    }

    // ------------------------------------------------------------ log

    public function test_log_channels_redact_sensitive_values(): void
    {
        foreach (['single', 'daily'] as $channel) {
            $this->assertContains(
                RedactSensitive::class,
                (array) config("logging.channels.{$channel}.tap"),
                "Saluran log \"{$channel}\" belum memakai penyamar data sensitif (opsi tap)."
            );
        }

        $path = storage_path('logs/security-test-'.uniqid().'.log');
        config(['logging.channels.security_test' => [
            'driver' => 'single', 'path' => $path, 'level' => 'debug', 'tap' => [RedactSensitive::class],
        ]]);

        Log::channel('security_test')->warning('Login gagal, header Authorization: Bearer abcDEF123456789', [
            'email' => 'budi@logitrack.test',
            'password' => 'rahasia-banget',
            'token' => '12|'.str_repeat('Ab1', 14),
            'nested' => ['api_key' => 'KUNCI-RAHASIA', 'shipment_id' => 7],
        ]);

        $content = (string) file_get_contents($path);
        @unlink($path);

        $this->assertStringContainsString('budi@logitrack.test', $content);
        $this->assertStringContainsString('"shipment_id":7', $content);
        $this->assertStringContainsString('[DISEMBUNYIKAN]', $content);

        foreach (['rahasia-banget', 'KUNCI-RAHASIA', 'abcDEF123456789', str_repeat('Ab1', 14)] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }
    }
}