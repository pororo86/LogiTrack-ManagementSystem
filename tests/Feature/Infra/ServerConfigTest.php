<?php

namespace Tests\Feature\Infra;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class ServerConfigTest extends TestCase
{
    private function read(string $relative): string
    {
        $path = base_path($relative);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** @return array<string, string> */
    private function envExample(): array
    {
        $values = [];

        foreach (preg_split('/\R/', $this->read('.env.production.example')) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = trim($value);
        }

        return $values;
    }

    /** @return array<string, string> nama program => isi bagiannya */
    private function supervisorPrograms(): array
    {
        $conf = $this->read('deploy/supervisor/logitrack.conf');
        preg_match_all('/^\[program:(\w+)\]\R(.*?)(?=^\[|\z)/ms', $conf, $matches, PREG_SET_ORDER);

        $programs = [];
        foreach ($matches as $set) {
            $programs[$set[1]] = $set[2];
        }

        return $programs;
    }

    /** Tidak boleh ada baris kosong yang diabaikan: komentar dan baris kosong dilewati. */
    private function codeLines(string $script): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/', $script)),
            fn (string $line) => $line !== '' && ! str_starts_with($line, '#')
        ));
    }

    // ------------------------------------------------------------ berkas dan akhir baris

    public function test_deploy_files_use_lf_line_endings_and_end_with_a_newline(): void
    {
        $files = ['.gitattributes', '.env.production.example'];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(base_path('deploy'), FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = ltrim(str_replace(base_path(), '', $file->getPathname()), '/\\');
            }
        }

        $this->assertGreaterThan(10, count($files));

        foreach ($files as $relative) {
            $content = $this->read($relative);

            $this->assertStringNotContainsString(
                "\r",
                $content,
                "{$relative} memakai CRLF. Ubah ke LF (lihat perintah PowerShell di panduan), bila tidak gagal di Linux."
            );
            $this->assertStringEndsWith("\n", $content, "{$relative} harus diakhiri baris baru.");
        }
    }

    public function test_gitattributes_forces_lf_for_server_files(): void
    {
        $attributes = $this->read('.gitattributes');

        $this->assertStringContainsString('deploy/** text eol=lf', $attributes);
        $this->assertStringContainsString('*.sh text eol=lf', $attributes);
    }

    // ------------------------------------------------------------ Supervisor

    public function test_supervisor_runs_reverb_and_two_kinds_of_workers_as_www_data(): void
    {
        $conf = $this->read('deploy/supervisor/logitrack.conf');
        $programs = $this->supervisorPrograms();

        $this->assertSame(['reports', 'reverb', 'worker'], collect(array_keys($programs))->sort()->values()->all());
        $this->assertStringContainsString('programs=reverb,worker,reports', $conf);

        foreach ($programs as $name => $body) {
            $this->assertStringContainsString('user=www-data', $body, $name);
            $this->assertStringContainsString('autorestart=true', $body, $name);
            $this->assertStringContainsString('/var/www/logitrack/current/artisan', $body, $name);
            $this->assertStringContainsString('stopasgroup=true', $body, $name);
        }

        $this->assertStringContainsString('numprocs=__WORKER_PROCS__', $programs['worker']);
        $this->assertStringContainsString('numprocs=1', $programs['reports']);
    }

    public function test_supervisor_timeouts_are_consistent_with_the_queue_settings(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');

        foreach (['worker', 'reports'] as $name) {
            $body = $this->supervisorPrograms()[$name];

            preg_match('/--timeout=(\d+)/', $body, $timeout);
            preg_match('/stopwaitsecs=(\d+)/', $body, $stop);

            $this->assertNotEmpty($timeout, "{$name}: --timeout tidak ditemukan");
            $this->assertNotEmpty($stop, "{$name}: stopwaitsecs tidak ditemukan");
            $this->assertGreaterThan((int) $timeout[1], (int) $stop[1], "{$name}: stopwaitsecs harus lebih besar dari --timeout");
            $this->assertGreaterThan((int) $timeout[1], $retryAfter, "{$name}: retry_after harus lebih besar dari --timeout");
        }
    }

    public function test_every_queue_is_consumed_and_laporan_has_its_own_worker(): void
    {
        $programs = $this->supervisorPrograms();

        preg_match('/--queue=([a-z,]+)/', $programs['worker'], $main);
        preg_match('/--queue=([a-z,]+)/', $programs['reports'], $low);

        $queues = collect(array_merge(explode(',', $main[1]), explode(',', $low[1])))->sort()->values()->all();

        $this->assertSame(['default', 'high', 'low'], $queues);
        $this->assertSame('low', $low[1], 'Laporan besar harus di worker terpisah supaya tidak menghalangi notifikasi.');
    }

    public function test_reverb_listens_on_loopback_where_nginx_and_env_expect_it(): void
    {
        $reverb = $this->supervisorPrograms()['reverb'];
        $this->assertStringContainsString('--host=127.0.0.1', $reverb);
        $this->assertStringContainsString('--port=8080', $reverb);

        $this->assertMatchesRegularExpression('/upstream logitrack_reverb \{\s*server 127\.0\.0\.1:8080;/', $this->read('deploy/nginx/logitrack.conf'));

        $env = $this->envExample();
        $this->assertSame('127.0.0.1', $env['REVERB_SERVER_HOST']);
        $this->assertSame('8080', $env['REVERB_SERVER_PORT']);
    }

    public function test_cron_runs_the_scheduler_every_minute_as_www_data(): void
    {
        $cron = $this->read('deploy/cron/logitrack');

        $this->assertMatchesRegularExpression('/^\* \* \* \* \* www-data .*artisan schedule:run/m', $cron);
        $this->assertStringContainsString('/var/www/logitrack/current', $cron);
    }

    // ------------------------------------------------------------ Redis dan PostgreSQL

    public function test_redis_is_local_only_password_protected_and_never_evicts_the_queue(): void
    {
        $conf = $this->read('deploy/redis/logitrack-redis.conf');

        $this->assertMatchesRegularExpression('/^bind 127\.0\.0\.1/m', $conf);
        $this->assertMatchesRegularExpression('/^protected-mode yes$/m', $conf);
        $this->assertMatchesRegularExpression('/^requirepass __REDIS_PASSWORD__$/m', $conf);
        $this->assertMatchesRegularExpression('/^appendonly yes$/m', $conf);
        $this->assertMatchesRegularExpression('/^maxmemory __REDIS_MAXMEMORY__$/m', $conf);
        $this->assertMatchesRegularExpression('/^maxmemory-policy volatile-lru$/m', $conf);
        $this->assertDoesNotMatchRegularExpression('/^maxmemory-policy allkeys/m', $conf);
        $this->assertDoesNotMatchRegularExpression('/^bind .*0\.0\.0\.0/m', $conf);
    }

    public function test_postgres_profiles_listen_locally_and_fit_their_servers(): void
    {
        $profiles = ['small' => 2048, 'standard' => 4096];

        // Koneksi yang dibutuhkan: 8 proses PHP-FPM + 3 worker + penjadwal + cadangan untuk psql dan migrasi.
        $needed = 8 + 3 + 1 + 10;

        foreach ($profiles as $profile => $ramMb) {
            $conf = $this->read("deploy/postgres/logitrack-{$profile}.conf");

            $this->assertMatchesRegularExpression("/^listen_addresses = 'localhost'$/m", $conf, $profile);

            preg_match('/^max_connections = (\d+)$/m', $conf, $connections);
            $this->assertGreaterThanOrEqual($needed, (int) $connections[1], "{$profile}: max_connections terlalu kecil");
            $this->assertLessThanOrEqual(100, (int) $connections[1], "{$profile}: max_connections terlalu besar untuk server ini");

            preg_match('/^shared_buffers = (\d+)MB$/m', $conf, $buffers);
            $this->assertLessThanOrEqual($ramMb * 0.25, (int) $buffers[1], "{$profile}: shared_buffers melebihi 25% RAM");
        }
    }

    // ------------------------------------------------------------ provision.sh

    public function test_provision_script_is_strict_and_does_not_expose_internal_ports(): void
    {
        $sh = $this->read('deploy/provision.sh');

        $this->assertStringContainsString('set -Eeuo pipefail', $sh);
        $this->assertStringContainsString('visudo -cf', $sh, 'Aturan sudo harus divalidasi sebelum dipasang.');

        $this->assertStringContainsString('ufw allow 80/tcp', $sh);
        $this->assertStringContainsString('ufw allow 443/tcp', $sh);
        $this->assertDoesNotMatchRegularExpression('/ufw allow[^\n]*(5432|6379|8080)/', $sh, 'Port internal tidak boleh dibuka.');

        $allowSsh = strpos($sh, 'ufw allow "${SSH_PORT}/tcp"');
        $enable = strpos($sh, 'ufw --force enable');
        $this->assertNotFalse($allowSsh);
        $this->assertNotFalse($enable);
        $this->assertLessThan($enable, $allowSsh, 'SSH harus diizinkan SEBELUM firewall diaktifkan, atau server terkunci.');
    }

    public function test_ssh_hardening_is_opt_in_validated_and_wins_over_cloud_init(): void
    {
        $sh = $this->read('deploy/provision.sh');

        $this->assertStringContainsString('HARDEN_SSH="${HARDEN_SSH:-0}"', $sh);
        $this->assertStringContainsString('sshd -t', $sh);
        $this->assertStringContainsString('/etc/ssh/sshd_config.d/00-logitrack.conf', $sh, 'Berkas bernomor 00 agar dibaca lebih dulu dan menang atas 50-cloud-init.');
        $this->assertStringContainsString('authorized_keys', $sh);
        $this->assertDoesNotMatchRegularExpression('/PasswordAuthentication yes/', $sh);
    }

    public function test_provision_script_never_contains_a_fixed_password(): void
    {
        $sh = $this->read('deploy/provision.sh');

        $this->assertStringContainsString('openssl rand -hex 24', $sh);
        $this->assertDoesNotMatchRegularExpression('/PASSWORD\s*=\s*["\']?(password|secret|admin|123456)/i', $sh);
        $this->assertStringContainsString('umask 077', $sh, 'Berkas rahasia harus dibuat dengan izin ketat.');
    }

    // ------------------------------------------------------------ deploy.sh dan rollback.sh

    public function test_deploy_script_is_strict_exclusive_and_refuses_root(): void
    {
        $sh = $this->read('deploy/deploy.sh');

        $this->assertStringContainsString('set -Eeuo pipefail', $sh);
        $this->assertStringContainsString('flock -n 9', $sh);
        $this->assertStringContainsString('--check', $sh);
        $this->assertStringContainsString('id -u', $sh);
        $this->assertStringContainsString('Jangan jalankan sebagai root', $sh);
        $this->assertStringContainsString('readlink -e', $sh, 'readlink -f menjawab "ada" untuk jalur yang tidak ada; pakai -e.');
    }

    public function test_deploy_script_orders_checks_migration_and_switch_safely(): void
    {
        $sh = $this->read('deploy/deploy.sh');

        $security = strpos($sh, 'artisan logitrack:security-check');
        $migrate = strpos($sh, 'artisan migrate --force');
        $optimize = strpos($sh, 'artisan optimize');
        $switch = strpos($sh, 'mv -Tf "$APP_ROOT/current.new"');

        foreach ([$security, $migrate, $optimize, $switch] as $position) {
            $this->assertNotFalse($position);
        }

        $this->assertLessThan($security, $migrate, 'Migrasi harus berjalan sebelum pemeriksaan keamanan.'
        );
        $this->assertLessThan($switch, $migrate, 'Migrasi harus sebelum pengalihan.');
        $this->assertLessThan($switch, $optimize, 'Cache harus siap sebelum pengalihan.');

        foreach (['logitrack:redis-check', 'logitrack:storage-check', 'queue:restart', 'reverb:restart', 'systemctl reload'] as $needle) {
            $this->assertStringContainsString($needle, $sh);
        }

        $this->assertStringContainsString('SWITCHED=1', $sh);
        $this->assertStringContainsString('Mengembalikan ke rilis sebelumnya', $sh, 'Uji asap yang gagal harus memulihkan rilis lama.');
    }

    public function test_every_recursive_delete_is_guarded_against_an_empty_variable(): void
    {
        foreach (['deploy/deploy.sh', 'deploy/rollback.sh', 'deploy/provision.sh', 'deploy/enable-https.sh', 'deploy/make-env.sh', 'deploy/smoke.sh'] as $file) {
            foreach ($this->codeLines($this->read($file)) as $line) {
                if (preg_match('/\brm\s+(-\w*r\w*f?|-rf|-fr)\b/', $line)) {
                    $this->assertStringContainsString(':?}', $line, "{$file}: rm -rf tanpa pengaman variabel kosong: {$line}");
                }
            }
        }
    }

    public function test_rollback_script_switches_atomically_and_warns_about_migrations(): void
    {
        $sh = $this->read('deploy/rollback.sh');

        $this->assertStringContainsString('set -Eeuo pipefail', $sh);
        $this->assertStringContainsString('mv -Tf', $sh);
        $this->assertStringContainsString('queue:restart', $sh);
        $this->assertStringContainsString('reverb:restart', $sh);
        $this->assertStringContainsString('TIDAK dibatalkan', $sh);
    }

    public function test_smoke_script_checks_exposed_ports_and_the_websocket_handshake(): void
    {
        $sh = $this->read('deploy/smoke.sh');

        $this->assertStringContainsString('for port in 5432 6379 8080', $sh);
        $this->assertStringContainsString('ss -ltnH', $sh);
        $this->assertStringContainsString('logitrack:security-check', $sh);
        $this->assertStringContainsString('Sec-WebSocket-Key', $sh);
        $this->assertStringContainsString('"101"', $sh);
    }

    public function test_make_env_replaces_every_placeholder_and_never_overwrites(): void
    {
        $sh = $this->read('deploy/make-env.sh');

        foreach (['APP_KEY', 'DB_PASSWORD', 'REDIS_PASSWORD', 'REVERB_APP_ID', 'REVERB_APP_KEY', 'REVERB_APP_SECRET'] as $key) {
            $this->assertStringContainsString("set_var {$key}", $sh);
        }

        $this->assertStringContainsString('[ ! -e "$TARGET" ]', $sh);
        $this->assertStringContainsString('install -m 640', $sh);
    }

    // ------------------------------------------------------------ .env.production.example

    public function test_production_env_example_is_safe_and_complete(): void
    {
        $env = $this->envExample();

        $expected = [
            'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'SESSION_SECURE_COOKIE' => 'true',
            'SESSION_DRIVER' => 'redis', 'CACHE_STORE' => 'redis', 'QUEUE_CONNECTION' => 'redis',
            'BROADCAST_CONNECTION' => 'reverb', 'REDIS_QUEUE_RETRY_AFTER' => '240',
            'CORS_ALLOW_LOCALHOST' => 'false', 'SECURITY_HSTS' => 'true',
            'PHOTO_DISK' => 'shared', 'REPORT_DISK' => 'shared',
            'SHARED_STORAGE_PATH' => '/var/lib/logitrack/shared', 'PHOTO_ACCEL_REDIRECT' => '/_protected/shared',
            'DB_HOST' => '127.0.0.1', 'REDIS_HOST' => '127.0.0.1', 'LOG_CHANNEL' => 'daily', 'LOG_LEVEL' => 'warning',
        ];

        foreach ($expected as $key => $value) {
            $this->assertSame($value, $env[$key] ?? null, "{$key} harus {$value}");
        }

        $this->assertSame('', $env['TRUSTED_PROXIES'], 'Nginx + FastCGI: TRUSTED_PROXIES dikosongkan.');
        $this->assertSame('', $env['APP_KEY'], 'Kunci aplikasi dibuat make-env.sh, bukan disimpan di Git.');
        $this->assertNotSame('postgres', $env['DB_USERNAME']);
        $this->assertNotSame('*', $env['REVERB_ALLOWED_ORIGINS']);
        $this->assertStringStartsWith('https://', $env['APP_URL']);
    }

    public function test_production_env_example_connects_to_reverb_over_loopback_without_tls(): void
    {
        $env = $this->envExample();

        // PHP -> Reverb: loopback tanpa TLS. Peramban -> Reverb: wss lewat Nginx.
        $this->assertSame('127.0.0.1', $env['REVERB_HOST']);
        $this->assertSame('8080', $env['REVERB_PORT']);
        $this->assertSame('http', $env['REVERB_SCHEME']);

        $this->assertSame('https', $env['REVERB_CLIENT_SCHEME']);
        $this->assertSame('443', $env['REVERB_CLIENT_PORT']);
        $this->assertSame($env['REVERB_CLIENT_HOST'], $env['REVERB_ALLOWED_ORIGINS']);
    }

    public function test_placeholders_in_the_env_example_are_the_ones_make_env_fills(): void
    {
        $env = $this->envExample();
        $sh = $this->read('deploy/make-env.sh');

        $this->assertSame('ISI_PASSWORD_KUAT', $env['DB_PASSWORD']);
        $this->assertSame('ISI_PASSWORD_REDIS', $env['REDIS_PASSWORD']);
        $this->assertStringContainsString('set_var DB_PASSWORD', $sh);
        $this->assertStringContainsString('set_var REDIS_PASSWORD', $sh);
        $this->assertStringContainsString('logitrack\.contoh\.com', $sh);
    }
}