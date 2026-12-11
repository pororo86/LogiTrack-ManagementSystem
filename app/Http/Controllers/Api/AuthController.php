<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use App\Http\Requests\Api\ChangePasswordRequest;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Http\Requests\Api\UpdateProfileRequest;
use App\Models\AuditLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email'))->first();

        if (! $user || ! Hash::check($request->string('password'), $user->password)) {
            Log::warning('auth.login_failed', ['email' => $request->input('email'), 'ip' => $request->ip()]);

            // 422, bukan 401, supaya Flutter tidak mengira sesi habis.
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        if (! $user->is_active) {
            Log::warning('auth.login_inactive', ['user_id' => $user->id]);

            return ApiResponse::error('Akun Anda nonaktif. Hubungi admin.', null, 403);
        }

        if (! $user->hasRole('driver') || ! $user->driver) {
            Log::warning('auth.login_not_driver', ['user_id' => $user->id]);

            return ApiResponse::error('Aplikasi ini khusus driver. Admin dan staff memakai panel web.', null, 403);
        }

        $device = $request->input('device_name', 'flutter');

        // Satu token aktif per perangkat: login ulang mencabut token lama.
        $user->tokens()->where('name', $device)->delete();

        $token = $user->createToken($device, ['driver'], now()->addDays(30));

        $user->forceFill(['last_login_at' => now()])->save();
        $user->driver->update(['last_seen_at' => now()]);

        Log::info('auth.login', ['user_id' => $user->id, 'device' => $device]);

        return ApiResponse::success([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($user->load('driver.vehicle')),
        ], 'Login berhasil');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(
            new UserResource($request->user()->load('driver.vehicle')),
            'Data pengguna'
        );
    }

        public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $driver = $user->driver;
        $data = $request->validated();

        $old = ['name' => $user->name, 'phone' => $user->phone, 'company_name' => $driver->company_name];

        DB::transaction(function () use ($user, $driver, $data) {
            if ($fields = Arr::only($data, ['name', 'phone'])) {
                $user->update($fields);
            }
            // Telepon disimpan di dua tabel, jaga agar tetap sama.
            if ($fields = Arr::only($data, ['phone', 'company_name'])) {
                $driver->update($fields);
            }
        });

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'profile.updated',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'old_values' => $old,
            'new_values' => Arr::only($data, ['name', 'phone', 'company_name']),
            'ip_address' => $request->ip(),
        ]);

        return ApiResponse::success(
            new UserResource($user->refresh()->load('driver.vehicle')),
            'Profil berhasil diperbarui'
        );
    }

        /** Ganti password sendiri. Perangkat lain keluar otomatis; perangkat ini tetap masuk. */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            Log::warning('auth.password_change_failed', ['user_id' => $user->id, 'ip' => $request->ip()]);

            // 422 (bukan 401): aplikasi mengeluarkan pengguna otomatis saat menerima 401.
            throw ValidationException::withMessages([
                'current_password' => ['Password saat ini salah.'],
            ]);
        }

        $current = $user->currentAccessToken();
        $revoked = 0;

        DB::transaction(function () use ($user, $request, $current, &$revoked): void {
            $user->forceFill([
                'password' => (string) $request->input('password'),   // di-hash otomatis oleh cast "hashed"
                'remember_token' => Str::random(60),
            ])->save();

            $others = $user->tokens();
            if ($current instanceof PersonalAccessToken) {
                $others->where('id', '!=', $current->id);
            }
            $revoked = $others->delete();

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'password.changed',
                'auditable_type' => User::class,
                'auditable_id' => $user->id,
                'new_values' => ['other_sessions_revoked' => $revoked],
                'ip_address' => $request->ip(),
            ]);
        });

        return ApiResponse::success(['other_sessions_revoked' => $revoked], 'Password berhasil diubah.');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        Log::info('auth.logout', ['user_id' => $request->user()->id]);

        return ApiResponse::success(null, 'Logout berhasil');
    }
}