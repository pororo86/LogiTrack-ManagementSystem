<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDriver
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $user?->loadMissing('driver');

        if (! $user || ! $user->driver) {
            abort(403, 'Akun ini bukan driver.');
        }

        // Lapisan kedua: token lama tidak berlaku bila akun dinonaktifkan.
        if (! $user->is_active) {
            abort(403, 'Akun Anda nonaktif. Hubungi admin.');
        }

        return $next($request);
    }
}