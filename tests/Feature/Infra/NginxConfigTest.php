<?php

namespace Tests\Feature\Infra;

use Tests\TestCase;

class NginxConfigTest extends TestCase
{
    private function read(string $relative): string
    {
        $path = base_path($relative);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** Ukuran Nginx/PHP ("6m", "8M") ke byte. */
    private function bytes(string $size): int
    {
        preg_match('/^(\d+)\s*([kmg]?)/i', trim($size), $m);
        $n = (int) $m[1];

        return match (strtolower($m[2] ?? '')) {
            'k' => $n * 1024,
            'm' => $n * 1024 * 1024,
            'g' => $n * 1024 * 1024 * 1024,
            default => $n,
        };
    }

    private function assertLooksSyntacticallyValid(string $conf, string $name): void
    {
        $this->assertSame(substr_count($conf, '{'), substr_count($conf, '}'), "{$name}: kurung kurawal tidak seimbang.");

        foreach (preg_split('/\R/', $conf) as $i => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '/[;{}]$/',
                $line,
                sprintf('%s baris %d tidak diakhiri ; { atau }: %s', $name, $i + 1, $line)
            );
        }
    }

    public function test_the_configuration_files_are_balanced_and_terminated(): void
    {
        $this->assertLooksSyntacticallyValid($this->read('deploy/nginx/logitrack.conf'), 'logitrack.conf');
        $this->assertLooksSyntacticallyValid($this->read('deploy/nginx/nginx.local.conf'), 'nginx.local.conf');
    }

    public function test_production_config_balances_two_pools_and_talks_fastcgi(): void
    {
        $conf = $this->read('deploy/nginx/logitrack.conf');

        $this->assertMatchesRegularExpression('/upstream logitrack_app \{[^}]*server unix:[^;]+;[^}]*server unix:[^;]+;[^}]*\}/s', $conf);
        $this->assertStringContainsString('fastcgi_pass logitrack_app;', $conf);

        foreach (['a', 'b'] as $pool) {
            $this->assertStringContainsString("/run/php/logitrack-{$pool}.sock", $conf);
            $this->assertStringContainsString("listen = /run/php/logitrack-{$pool}.sock", $this->read("deploy/php-fpm/logitrack-{$pool}.conf"));
        }
    }

    public function test_https_is_enforced_with_modern_tls_and_no_version_leak(): void
    {
        $conf = $this->read('deploy/nginx/logitrack.conf');

        $this->assertMatchesRegularExpression('/listen 80;.*return 301 https:\/\/\$host\$request_uri;/s', $conf);
        $this->assertStringContainsString('ssl_protocols       TLSv1.2 TLSv1.3;', $conf);
        $this->assertDoesNotMatchRegularExpression('/TLSv1(\.0|\.1)?[ ;]/', str_replace('TLSv1.2', '', str_replace('TLSv1.3', '', $conf)));
        $this->assertStringContainsString('server_tokens off;', $conf);
        $this->assertStringNotContainsString('autoindex on', $conf);
    }

    public function test_fastcgi_tells_php_the_request_is_https_and_hides_dotfiles(): void
    {
        $conf = $this->read('deploy/nginx/logitrack.conf');

        $include = strpos($conf, 'include fastcgi_params;');
        $https = strpos($conf, 'fastcgi_param HTTPS on;');

        $this->assertNotFalse($include);
        $this->assertNotFalse($https);
        $this->assertGreaterThan($include, $https, 'HTTPS on harus SETELAH include fastcgi_params (yang terakhir menang).');

        $this->assertMatchesRegularExpression('/location ~ \/\\\\\.\(\?!well-known\) \{\s*deny all;/', $conf);
    }

    public function test_upload_limits_agree_across_nginx_php_and_laravel(): void
    {
        $conf = $this->read('deploy/nginx/logitrack.conf');
        preg_match('/client_max_body_size\s+(\S+);/', $conf, $nginx);
        $this->assertNotEmpty($nginx, 'client_max_body_size tidak ditemukan.');
        $nginxBytes = $this->bytes($nginx[1]);

        $photoBytes = (int) config('logitrack.photo.max_kb') * 1024;
        $this->assertGreaterThan($photoBytes, $nginxBytes, 'Nginx harus mengizinkan foto terbesar yang diterima Laravel.');

        foreach (['a', 'b'] as $pool) {
            $fpm = $this->read("deploy/php-fpm/logitrack-{$pool}.conf");

            preg_match('/post_max_size\]\s*=\s*(\S+)/', $fpm, $post);
            preg_match('/upload_max_filesize\]\s*=\s*(\S+)/', $fpm, $upload);

            $this->assertGreaterThanOrEqual($nginxBytes, $this->bytes($post[1]), "Pool {$pool}: post_max_size harus >= batas Nginx.");
            $this->assertGreaterThan($photoBytes, $this->bytes($upload[1]), "Pool {$pool}: upload_max_filesize harus > foto terbesar.");
        }
    }

    public function test_pools_are_identical_apart_from_name_and_socket(): void
    {
        $normalise = fn (string $text, string $pool) => str_replace("logitrack-{$pool}", 'logitrack-X', str_replace("[logitrack-{$pool}]", '[logitrack-X]', $text));

        $this->assertSame(
            $normalise($this->read('deploy/php-fpm/logitrack-a.conf'), 'a'),
            $normalise($this->read('deploy/php-fpm/logitrack-b.conf'), 'b')
        );
    }

    public function test_websocket_proxy_upgrades_the_connection_and_keeps_it_open(): void
    {
        foreach (['deploy/nginx/logitrack.conf', 'deploy/nginx/nginx.local.conf'] as $file) {
            $conf = $this->read($file);

            $this->assertMatchesRegularExpression('/location \/app \{[^}]*proxy_set_header Upgrade \$http_upgrade;[^}]*proxy_set_header Connection \$connection_upgrade;/s', $conf, $file);
            $this->assertMatchesRegularExpression('/location \/app \{[^}]*proxy_http_version 1\.1;/s', $conf, $file);

            preg_match('/location \/app \{[^}]*proxy_read_timeout (\d+)s;/s', $conf, $t);
            $this->assertGreaterThanOrEqual(600, (int) ($t[1] ?? 0), "{$file}: koneksi WebSocket terlalu cepat diputus.");
        }
    }

    public function test_reverb_is_only_reachable_on_localhost(): void
    {
        $conf = $this->read('deploy/nginx/logitrack.conf');

        $this->assertMatchesRegularExpression('/upstream logitrack_reverb \{\s*server 127\.0\.0\.1:8080;/', $conf);
        $this->assertStringNotContainsString('0.0.0.0:8080', $conf);
    }

    public function test_protected_photo_location_is_internal_and_matches_the_laravel_prefix(): void
    {
        $conf = $this->read('deploy/nginx/logitrack.conf');

        $this->assertMatchesRegularExpression(
            '/location \/_protected\/shared\/ \{\s*internal;\s*alias \/var\/lib\/logitrack\/shared\/;[^}]*nosniff/s',
            $conf
        );

        $example = $this->read('.env.production.example');
        $this->assertMatchesRegularExpression('/^PHOTO_ACCEL_REDIRECT=\/_protected\/shared$/m', $example);
        $this->assertMatchesRegularExpression('/^SHARED_STORAGE_PATH=\/var\/lib\/logitrack\/shared$/m', $example);
        $this->assertMatchesRegularExpression('/^TRUSTED_PROXIES=$/m', $example, 'Produksi FastCGI: TRUSTED_PROXIES dikosongkan.');
    }

    public function test_login_and_upload_paths_are_rate_limited_at_the_edge(): void
    {
        foreach (['deploy/nginx/logitrack.conf', 'deploy/nginx/nginx.local.conf'] as $file) {
            $conf = $this->read($file);

            $this->assertStringContainsString('"/api/login"   $binary_remote_addr;', $conf, $file);
            $this->assertStringContainsString('validations$"   $binary_remote_addr;', $conf, $file);
            $this->assertStringContainsString('limit_req_status 429;', $conf, $file);
            $this->assertMatchesRegularExpression('/limit_req zone=lt_login\s+burst=\d+ nodelay;/', $conf, $file);
            $this->assertMatchesRegularExpression('/limit_req zone=lt_upload burst=\d+ nodelay;/', $conf, $file);
        }
    }

    public function test_local_test_config_is_clearly_marked_as_not_for_production(): void
    {
        $local = $this->read('deploy/nginx/nginx.local.conf');

        $this->assertStringContainsString('X-Upstream', $local);
        $this->assertStringNotContainsString('X-Upstream', $this->read('deploy/nginx/logitrack.conf'), 'Header uji tidak boleh ikut ke produksi.');
    }
}