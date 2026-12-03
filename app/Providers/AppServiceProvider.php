<?php

namespace App\Providers;

use App\Models\Shipment;
use App\Observers\ShipmentObserver;
use App\Support\ProxyConfig;
use App\Support\LoginTheme;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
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
        ProxyConfig::apply();
        ProxyConfig::alignScheme((string) config('app.url'), app()->environment());

        LoginTheme::register();
        RateLimiter::for('login', function (Request $request) {
            return [
                Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        // Unggah foto bukti: lebih ketat dari API biasa karena berat bagi server.
        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(40)->by('user:'.($request->user()?->id ?: $request->ip()));
        });

        // API umum: 120/menit per user (tracking lokasi tiap 10 detik masih aman)
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

                // Tampilkan tanggal di panel admin dalam WIB (data tetap disimpan UTC).
        if (class_exists(\Filament\Support\Facades\FilamentTimezone::class)) {
            \Filament\Support\Facades\FilamentTimezone::set('Asia/Jakarta');
        }

                // /up dipakai penyeimbang beban (Nginx) dan pemantau server: gagal bila DB atau Redis mati.
        Event::listen(DiagnosingHealth::class, function () {
            DB::select('select 1');

            if (config('cache.default') === 'redis') {
                Redis::connection('cache')->ping();
            }
        });

        Shipment::observe(ShipmentObserver::class);
    }
}
