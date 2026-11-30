<?php

namespace Tests\Feature\Infra;

use App\Support\ProxyConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trustNobody();
    }

    protected function tearDown(): void
    {
        $this->trustNobody();
        parent::tearDown();
    }

    /** Keadaan awal yang pasti, apa pun isi .env pengembang atau tes sebelumnya. */
    private function trustNobody(): void
    {
        config(['logitrack.trusted_proxies' => []]);
        ProxyConfig::apply();
    }

    private function failedLogin(string $email, string $clientIp): TestResponse
    {
        return $this->withHeaders(['X-Forwarded-For' => $clientIp])
            ->postJson('http://localhost/api/login', ['email' => $email, 'password' => 'salah']);
    }

    /** Alamat eksplisit http: alamat relatif memakai APP_URL, dan bila APP_URL https permintaannya sudah https. */
    private function hstsAfterForwardedHttps(): ?string
    {
        config(['logitrack.security.hsts' => true, 'logitrack.security.hsts_max_age' => 300]);

        return $this->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://localhost/api/ping')
            ->headers->get('Strict-Transport-Security');
    }

    /** Persis permintaan yang diteruskan Nginx lokal: dibuka di https://localhost:8443, diteruskan ke Laravel lewat HTTP. */
    private function adminLocationFromNginx(): string
    {
        return (string) $this->call('GET', 'http://localhost:8443/admin', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'localhost:8443',
            'HTTP_X_FORWARDED_PORT' => '8443',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
        ])->headers->get('Location');
    }

    // ------------------------------------------------------------ isolasi dari .env pengembang

    public function test_the_test_environment_does_not_depend_on_the_developer_env_file(): void
    {
        $this->assertSame(
            'http://localhost',
            config('app.url'),
            'phpunit.xml harus memaksa APP_URL=http://localhost; kalau tidak, alamat relatif di test mengikuti .env pengembang.'
        );
    }

    // ------------------------------------------------------------ perilaku pembatas laju

    public function test_each_client_is_limited_separately_behind_a_trusted_proxy(): void
    {
        TrustProxies::at('*');   // pengirim langsung (127.0.0.1) dianggap proksi tepercaya

        for ($i = 1; $i <= 20; $i++) {
            $this->failedLogin("a{$i}@t.test", '203.0.113.10')->assertStatus(422);
        }

        $this->failedLogin('a21@t.test', '203.0.113.10')->assertStatus(429);   // klien A terkunci
        $this->failedLogin('b1@t.test', '203.0.113.11')->assertStatus(422);    // klien B tidak ikut terkunci
    }

    public function test_x_forwarded_for_cannot_bypass_the_limiter_when_the_sender_is_not_trusted(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            // Penyerang memutar alamat palsu di setiap permintaan.
            $this->failedLogin("a{$i}@t.test", "198.51.100.{$i}")->assertStatus(422);
        }

        $this->failedLogin('a21@t.test', '198.51.100.99')->assertStatus(429);
    }

    public function test_security_check_rejects_wildcard_trusted_proxies_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['logitrack.trusted_proxies' => ['*']]);

        $this->artisan('logitrack:security-check')
            ->expectsOutputToContain('TRUSTED_PROXIES')
            ->assertExitCode(1);
    }

    // ------------------------------------------------------------ kepercayaan terhadap header proksi

    public function test_request_is_secure_behind_a_trusted_https_proxy_only(): void
    {
        $this->assertNull($this->hstsAfterForwardedHttps());   // pengirim belum dipercaya

        TrustProxies::at('*');

        $this->assertSame('max-age=300', $this->hstsAfterForwardedHttps());
    }

    public function test_configured_proxies_are_applied_to_the_middleware(): void
    {
        config(['logitrack.trusted_proxies' => ['127.0.0.1']]);   // alamat klien di test: 127.0.0.1

        ProxyConfig::apply();

        $this->assertSame('max-age=300', $this->hstsAfterForwardedHttps());
    }

    public function test_emptying_the_list_withdraws_trust_that_was_granted_before(): void
    {
        config(['logitrack.trusted_proxies' => ['127.0.0.1']]);
        ProxyConfig::apply();
        $this->assertSame('max-age=300', $this->hstsAfterForwardedHttps());   // dipercaya

        config(['logitrack.trusted_proxies' => []]);
        ProxyConfig::apply();
        $this->assertNull($this->hstsAfterForwardedHttps());                  // dicabut lagi
    }

    public function test_a_sender_outside_the_list_is_not_trusted(): void
    {
        config(['logitrack.trusted_proxies' => ['10.0.0.5']]);   // bukan 127.0.0.1

        ProxyConfig::apply();

        $this->assertNull($this->hstsAfterForwardedHttps());
    }

    // ------------------------------------------------------------ pengalihan login, menyeluruh

    public function test_login_redirect_uses_https_behind_a_trusted_proxy(): void
    {
        config(['logitrack.trusted_proxies' => ['127.0.0.1']]);
        ProxyConfig::apply();

        $this->assertStringStartsWith('https://localhost:8443/admin/login', $this->adminLocationFromNginx());
    }

    public function test_login_redirect_stays_http_when_the_proxy_is_not_trusted(): void
    {
        $this->assertStringStartsWith('http://localhost:8443/admin/login', $this->adminLocationFromNginx());
    }

    public function test_an_https_app_url_makes_links_https_even_when_the_proxy_is_not_trusted(): void
    {
        $this->assertTrue(ProxyConfig::alignScheme('https://logitrack.example.com'));

        $this->assertStringStartsWith('https://localhost:8443/admin/login', $this->adminLocationFromNginx());
    }

    public function test_an_http_app_url_never_forces_the_scheme(): void
    {
        $this->assertFalse(ProxyConfig::alignScheme('http://localhost'));
        $this->assertFalse(ProxyConfig::alignScheme(''));
    }

        public function test_the_scheme_is_never_forced_outside_production(): void
    {
        $this->assertFalse(ProxyConfig::alignScheme('https://localhost:8443', 'local'));
        $this->assertFalse(ProxyConfig::alignScheme('https://localhost:8443', 'testing'));
        $this->assertTrue(ProxyConfig::alignScheme('https://logitrack.example.com', 'production'));
    }

    public function test_direct_http_access_keeps_http_asset_urls_in_development(): void
    {
        config(['app.url' => 'https://localhost:8443']);   // seperti .env lokal saat menguji Nginx

        ProxyConfig::alignScheme((string) config('app.url'), app()->environment());   // seperti AppServiceProvider::boot()

        $html = $this->call('GET', 'http://127.0.0.1:8002/admin/login')->assertOk()->getContent();

        $this->assertStringNotContainsString('https://127.0.0.1:8002/', $html, 'Aset halaman yang dibuka lewat http tidak boleh https.');
    }

    public function test_the_provider_passes_the_environment_to_alignscheme(): void
    {
        $provider = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));

        $this->assertMatchesRegularExpression('/alignScheme\([^;]*environment\(\)/', $provider);
    }
    // ------------------------------------------------------------ sambungan dan kebersihan

    public function test_wiring_does_not_read_env_inside_bootstrap_app(): void
    {
        $bootstrap = (string) file_get_contents(base_path('bootstrap/app.php'));

        $this->assertStringNotContainsString(
            "env('TRUSTED_PROXIES'",
            $bootstrap,
            'env() di bootstrap/app.php dibaca sebelum .env dimuat, hasilnya selalu kosong. Pakai ProxyConfig::apply().'
        );
        $this->assertStringNotContainsString('trustProxies(', $bootstrap);

        $provider = (string) file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringContainsString('ProxyConfig::apply()', $provider);
        $this->assertStringContainsString('ProxyConfig::alignScheme(', $provider);
    }

    public function test_the_debug_route_is_gone(): void
    {
        $this->get('http://localhost/__proxy-debug')->assertNotFound();
    }
}