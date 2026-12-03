<?php

namespace App\Support;

use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Throwable;

/**
 * Tampilan login dua kolom di halaman login Filament yang sama (/admin/login).
 * Hanya TAMPILAN: HTML tambahan lewat render hook resmi, CSS, dan teks terjemahan.
 * Tidak menyentuh logika login. Mematikan: LOGIN_THEME=false di .env, lalu php artisan config:clear.
 */
final class LoginTheme
{
    public const PAGE = 'Filament\\Auth\\Pages\\Login';

    /** Titik sisip => [tampilan, dibatasi ke halaman login?]. */
    private const HOOKS = [
        'SIMPLE_LAYOUT_START' => ['filament.login-theme.top', true],
        'SIMPLE_LAYOUT_END' => ['filament.login-theme.bottom', true],
        'AUTH_LOGIN_FORM_BEFORE' => ['filament.login-theme.card-top', false],
        'AUTH_LOGIN_FORM_AFTER' => ['filament.login-theme.card-bottom', false],
    ];

    public static function register(): void
    {
        if (! config('logitrack.login_theme', true)) {
            return;
        }

        if (! class_exists(self::PAGE) || ! class_exists(FilamentView::class) || ! class_exists(PanelsRenderHook::class)) {
            return;
        }

        // Semua atau tidak sama sekali: bila satu titik sisip tidak dikenal versi Filament ini,
        // halaman tetap bawaan (tidak setengah jadi).
        foreach (array_keys(self::HOOKS) as $constant) {
            if (! defined(PanelsRenderHook::class.'::'.$constant)) {
                return;
            }
        }

        try {
            foreach (self::HOOKS as $constant => [$view, $scoped]) {
                $hook = constant(PanelsRenderHook::class.'::'.$constant);
                $callback = fn () => view($view);

                if ($scoped) {
                    FilamentView::registerRenderHook($hook, $callback, scopes: self::PAGE);
                } else {
                    FilamentView::registerRenderHook($hook, $callback);
                }
            }
        } catch (Throwable $e) {
            report($e);   // kegagalan tampilan tidak boleh mengganggu aplikasi
        }
    }
}