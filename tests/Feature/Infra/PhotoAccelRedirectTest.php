<?php

namespace Tests\Feature\Infra;

use App\Models\Driver;
use App\Models\Shipment;
use App\Models\ShipmentValidation;
use App\Models\User;
use App\Models\ValidationPhoto;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoAccelRedirectTest extends TestCase
{
    use RefreshDatabase;

    private ShipmentValidation $validation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
        Storage::fake('shared');
        config(['logitrack.photo.accel_redirect' => '/_protected/shared']);

        $user = $this->userWithRole('driver');
        $driver = Driver::create(['user_id' => $user->id, 'driver_code' => 'DRV-A']);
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

    private function photoOn(string $disk, ?string $thumb = null): ValidationPhoto
    {
        $path = 'validations/2026/11/1/foto.jpg';
        Storage::disk($disk)->put($path, 'ISI-ASLI');

        if ($thumb !== null) {
            Storage::disk($disk)->put($thumb, 'ISI-THUMB');
        }

        return ValidationPhoto::create([
            'validation_id' => $this->validation->id, 'disk' => $disk, 'file_path' => $path,
            'mime_type' => 'image/jpeg', 'file_size' => 8, 'thumbnail_path' => $thumb,
            'processed_at' => $thumb ? now() : null,
        ]);
    }

    public function test_authorised_viewers_get_an_accel_redirect_for_the_shared_disk(): void
    {
        $photo = $this->photoOn('shared');

        $response = $this->actingAs($this->userWithRole('admin'))
            ->get(route('media.validation-photo', $photo))
            ->assertOk();

        $this->assertSame('/_protected/shared/validations/2026/11/1/foto.jpg', $response->headers->get('X-Accel-Redirect'));
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('', $response->getContent());   // Nginx yang mengirim isinya
    }

    public function test_unauthorised_requests_never_receive_the_redirect_header(): void
    {
        $photo = $this->photoOn('shared');

        $guest = $this->get(route('media.validation-photo', $photo))->assertForbidden();
        $this->assertNull($guest->headers->get('X-Accel-Redirect'));

        $driver = $this->userWithRole('driver');
        $other = $this->actingAs($driver)->get(route('media.validation-photo', $photo))->assertForbidden();
        $this->assertNull($other->headers->get('X-Accel-Redirect'));
    }

    public function test_other_disks_and_a_missing_prefix_keep_streaming_through_php(): void
    {
        $local = $this->photoOn('local');
        $admin = $this->userWithRole('admin');

        $streamed = $this->actingAs($admin)->get(route('media.validation-photo', $local))->assertOk();
        $this->assertNull($streamed->headers->get('X-Accel-Redirect'));
        $this->assertSame('ISI-ASLI', $streamed->streamedContent());

        config(['logitrack.photo.accel_redirect' => '']);
        $shared = $this->photoOn('shared');

        $plain = $this->actingAs($admin)->get(route('media.validation-photo', $shared))->assertOk();
        $this->assertNull($plain->headers->get('X-Accel-Redirect'));
        $this->assertSame('ISI-ASLI', $plain->streamedContent());
    }

    public function test_a_missing_file_is_404_and_never_redirected(): void
    {
        $photo = $this->photoOn('shared');
        Storage::disk('shared')->delete($photo->file_path);

        $response = $this->actingAs($this->userWithRole('admin'))
            ->get(route('media.validation-photo', $photo))
            ->assertNotFound();

        $this->assertNull($response->headers->get('X-Accel-Redirect'));
    }

    public function test_thumbnails_use_their_own_path_and_fall_back_to_the_original(): void
    {
        $admin = $this->userWithRole('admin');
        $withThumb = $this->photoOn('shared', 'validations/2026/11/1/thumb_foto.jpg');

        $thumb = $this->actingAs($admin)->get(route('media.validation-photo.thumb', $withThumb))->assertOk();
        $this->assertSame('/_protected/shared/validations/2026/11/1/thumb_foto.jpg', $thumb->headers->get('X-Accel-Redirect'));

        Storage::disk('shared')->delete('validations/2026/11/1/thumb_foto.jpg');   // thumbnail hilang

        $fallback = $this->actingAs($admin)->get(route('media.validation-photo.thumb', $withThumb))->assertOk();
        $this->assertSame('/_protected/shared/validations/2026/11/1/foto.jpg', $fallback->headers->get('X-Accel-Redirect'));
    }
}