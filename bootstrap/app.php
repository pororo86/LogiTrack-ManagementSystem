<?php

use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use App\Http\Middleware\SecurityHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Percayai Nginx Reverse Proxy pada localhost.
        $middleware->trustProxies(
            at: '127.0.0.1',
            headers: Request::HEADER_X_FORWARDED_FOR |
                     Request::HEADER_X_FORWARDED_HOST |
                     Request::HEADER_X_FORWARDED_PORT |
                     Request::HEADER_X_FORWARDED_PROTO
        );

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'driver' => \App\Http\Middleware\EnsureDriver::class,
        ]);

        // Pertahankan SecurityHeaders dari Phase 30.
        $middleware->append(SecurityHeaders::class);
    })    ->withExceptions(function (Exceptions $exceptions): void {
        // Semua error di /api/* dijawab JSON, tidak pernah redirect ke halaman login.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null; // panel Filament dan web biasa tidak disentuh
            }

            if ($e instanceof ValidationException) {
                return ApiResponse::error('Data yang dikirim tidak valid.', $e->errors(), 422);
            }
            if ($e instanceof AuthenticationException) {
                return ApiResponse::error('Token tidak valid atau sudah berakhir. Silakan login kembali.', null, 401);
            }
            if ($e instanceof AccessDeniedHttpException) {
                return ApiResponse::error('Anda tidak memiliki akses untuk tindakan ini.', null, 403);
            }
            if ($e instanceof NotFoundHttpException) {
                return ApiResponse::error('Data atau alamat yang diminta tidak ditemukan.', null, 404);
            }
            if ($e instanceof TooManyRequestsHttpException) {
                return ApiResponse::error('Terlalu banyak permintaan. Coba lagi sebentar lagi.', null, 429, $e->getHeaders());
            }
            if ($e instanceof HttpExceptionInterface) {
                return ApiResponse::error($e->getMessage() ?: 'Permintaan gagal.', null, $e->getStatusCode());
            }

            // Error tak terduga: saat debug biarkan Laravel menampilkan detail.
            if (config('app.debug')) {
                return null;
            }

            return ApiResponse::error('Terjadi kesalahan pada server.', null, 500);
        });
    })->create();