<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'logitrack.security.csp' => 'report-only',
            'logitrack.security.hsts' => false,
            'logitrack.security.hsts_max_age' => 300,
            'logitrack.realtime.scheme' => 'http',
            'logitrack.realtime.host' => '127.0.0.1',
            'logitrack.realtime.port' => 8080,
        ]);
    }

    public function test_html_pages_carry_the_basic_security_headers(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');

        $this->assertStringContainsString(
            'camera=()',
            (string) $this->get('/admin/login')->headers->get('Permissions-Policy')
        );
    }

    public function test_csp_is_report_only_by_default_and_names_the_websocket_origin(): void
    {
        $response = $this->get('/admin/login')->assertOk();

        $response->assertHeaderMissing('Content-Security-Policy');

        $policy = (string) $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString("connect-src 'self' ws://127.0.0.1:8080", $policy);
    }

    public function test_csp_can_be_enforced_or_switched_off(): void
    {
        config(['logitrack.security.csp' => 'enforce']);
        $this->get('/admin/login')
            ->assertHeader('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');

        config(['logitrack.security.csp' => 'off']);
        $this->get('/admin/login')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_websocket_origin_follows_the_scheme(): void
    {
        config([
            'logitrack.realtime.scheme' => 'https',
            'logitrack.realtime.host' => 'logitrack.contoh.com',
            'logitrack.realtime.port' => 443,
        ]);

        $policy = (string) $this->get('/admin/login')->headers->get('Content-Security-Policy-Report-Only');

        $this->assertStringContainsString('wss://logitrack.contoh.com:443', $policy);
    }

    public function test_json_responses_get_headers_but_no_csp(): void
    {
        $this->getJson('/api/ping')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_hsts_is_sent_only_over_https_and_only_when_enabled(): void
    {
        config(['logitrack.security.hsts' => true]);

        $this->get('https://localhost/api/ping')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=300');

        $this->get('http://localhost/api/ping')
            ->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_stays_off_when_disabled(): void
    {
        config(['logitrack.security.hsts' => false]);

        $this->get('https://localhost/api/ping')->assertHeaderMissing('Strict-Transport-Security');
    }
}