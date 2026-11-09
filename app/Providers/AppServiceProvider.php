<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
        public function boot(): void
    {
        // 5 percobaan login per menit per kombinasi email + IP
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        // API umum: 120/menit per user (tracking lokasi tiap 10 detik masih aman)
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

                // Tampilkan tanggal di panel admin dalam WIB (data tetap disimpan UTC).
        if (class_exists(\Filament\Support\Facades\FilamentTimezone::class)) {
            \Filament\Support\Facades\FilamentTimezone::set('Asia/Jakarta');
        }
    }
}
