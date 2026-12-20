<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'X-Permitted-Cross-Domain-Policies' => 'none',
        ];

        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        // HSTS hanya bermakna (dan hanya boleh dikirim) lewat HTTPS.
        if (config('logitrack.security.hsts') && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age='.max(0, (int) config('logitrack.security.hsts_max_age', 300)));
        }

        // CSP hanya untuk halaman HTML.
        $mode = (string) config('logitrack.security.csp', 'report-only');
        if ($mode !== 'off' && str_contains((string) $headers->get('Content-Type'), 'text/html')) {
            $name = $mode === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
            $headers->set($name, $this->policy());
        }

        return $response;
    }

    /**
     * 'unsafe-inline' dan 'unsafe-eval' tetap ada karena Filament dan Alpine membutuhkannya.
     * Nilai praktis kebijakan ini: frame-ancestors, base-uri, form-action, object-src,
     * dan daftar tujuan sambungan (connect-src).
     */
    private function policy(): string
    {
        $realtime = (array) config('logitrack.realtime');
        $socket = (($realtime['scheme'] ?? 'http') === 'https' ? 'wss' : 'ws')
            .'://'.($realtime['host'] ?? '127.0.0.1').':'.($realtime['port'] ?? 8080);

        $imageHosts = ['https://tile.openstreetmap.org', 'https://cdnjs.cloudflare.com'];
        if ($photoHost = $this->photoStorageHost()) {
            $imageHosts[] = $photoHost;
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.bunny.net",
            "img-src 'self' data: blob: ".implode(' ', $imageHosts),
            "font-src 'self' data: https://fonts.bunny.net",
            "connect-src 'self' {$socket}",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ]);
    }

    /** Foto di R2/S3 dibuka lewat link bertanda tangan ke host lain, jadi host itu harus boleh untuk <img>. */
    private function photoStorageHost(): ?string
    {
        $disk = (array) config('filesystems.disks.'.config('logitrack.photo.disk', 'local'), []);
        if (($disk['driver'] ?? null) !== 's3') {
            return null;
        }

        $endpoint = (string) ($disk['endpoint'] ?? '');
        $host = parse_url($endpoint, PHP_URL_HOST);
        if (! $host) {
            return 'https://*.amazonaws.com';
        }

        // R2: link bertanda tangan memakai <bucket>.<account>.r2.cloudflarestorage.com atau path-style.
        return 'https://'.$host.' https://*.'.$host;
    }
}
