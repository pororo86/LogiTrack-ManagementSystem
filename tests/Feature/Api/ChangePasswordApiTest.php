<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChangePasswordApiTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'PasswordLama123';

    private const NEW = 'PasswordBaru456';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create([
            'email' => 'budi.uji@logitrack.test',
            'password' => self::OLD,
            'is_active' => true,
        ]);
        $this->user->assignRole('driver');
        Driver::create(['user_id' => $this->user->id, 'driver_code' => 'DRV-PW']);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'current_password' => self::OLD,
            'password' => self::NEW,
            'password_confirmation' => self::NEW,
        ], $override);
    }

    private function token(string $device): string
    {
        $this->app['auth']->forgetGuards();

        return (string) $this->postJson('/api/login', [
            'email' => $this->user->email,
            'password' => self::OLD,
            'device_name' => $device,
        ])->assertOk()->json('data.token');
    }

    private function change(string $token, array $override = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->putJson('/api/me/password', $this->payload($override));
    }

    public function test_it_requires_authentication(): void
    {
        $this->putJson('/api/me/password', $this->payload())->assertUnauthorized();
    }

    public function test_it_changes_the_password_and_only_the_new_one_logs_in(): void
    {
        $token = $this->token('hp-a');

        $response = $this->change($token)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Password berhasil diubah.');

        $this->assertStringNotContainsString(self::NEW, $response->getContent());
        $this->assertStringNotContainsString(self::OLD, $response->getContent());
        $this->assertTrue(Hash::check(self::NEW, $this->user->fresh()->password));

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => self::OLD, 'device_name' => 'x'])
            ->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => self::NEW, 'device_name' => 'x'])
            ->assertOk();
    }

    public function test_a_wrong_current_password_is_a_validation_error_not_a_logout(): void
    {
        $token = $this->token('hp-a');

        $this->change($token, ['current_password' => 'salah-banget'])
            ->assertStatus(422)   // bukan 401: aplikasi tidak boleh mengeluarkan pengguna
            ->assertJsonPath('errors.current_password.0', 'Password saat ini salah.');

        $this->assertTrue(Hash::check(self::OLD, $this->user->fresh()->password));
    }

    public function test_weak_passwords_are_rejected_with_indonesian_messages(): void
    {
        $token = $this->token('hp-a');

        $cases = [
    [
        'password' => 'Abc12345',
        'message' => 'Password baru minimal 10 karakter.',
    ],
    [
        'password' => 'passwordpanjangsekali',
        'message' => 'Password baru harus mengandung huruf dan angka.',
    ],
    [
        'password' => '12345678901234',
        'message' => 'Password baru harus mengandung huruf dan angka.',
    ],
];

foreach ($cases as $case) {
    $this->change($token, [
        'password' => $case['password'],
        'password_confirmation' => $case['password'],
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.password.0', $case['message']);
}

        $this->assertTrue(Hash::check(self::OLD, $this->user->fresh()->password));
    }

    public function test_a_mismatched_confirmation_and_an_unchanged_password_are_rejected(): void
    {
        $token = $this->token('hp-a');

        $this->change($token, ['password_confirmation' => 'PasswordBaru457'])
            ->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'Konfirmasi password baru tidak sama.');

        $this->change($token, ['password' => self::OLD, 'password_confirmation' => self::OLD])
            ->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'Password baru harus berbeda dari password saat ini.');
    }

    public function test_other_devices_are_signed_out_but_this_one_stays(): void
    {
        $a = $this->token('hp-a');
        $b = $this->token('hp-b');

        $this->change($a)->assertOk()->assertJsonPath('data.other_sessions_revoked', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($a)->getJson('/api/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($b)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_it_is_limited_to_five_attempts_per_minute(): void
    {
        $token = $this->token('hp-a');

        for ($i = 0; $i < 5; $i++) {
            $this->change($token, ['current_password' => 'salah-'.$i])->assertStatus(422);
        }

        $this->change($token)->assertStatus(429);   // bahkan yang benar pun ditahan
        $this->assertTrue(Hash::check(self::OLD, $this->user->fresh()->password));
    }

    public function test_a_token_without_the_driver_ability_is_refused(): void
    {
        Sanctum::actingAs($this->user, ['admin']);

        $this->putJson('/api/me/password', $this->payload())->assertForbidden();
    }

    public function test_the_audit_log_records_the_change_without_any_password(): void
    {
        $this->change($this->token('hp-a'))->assertOk();

        $log = AuditLog::where('action', 'password.changed')->firstOrFail();

        $this->assertSame($this->user->id, (int) $log->auditable_id);

        $dump = json_encode($log->toArray());
        $this->assertStringNotContainsString(self::NEW, (string) $dump);
        $this->assertStringNotContainsString(self::OLD, (string) $dump);
    }
}