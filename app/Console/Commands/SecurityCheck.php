<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Throwable;

class SecurityCheck extends Command
{
    protected $signature = 'logitrack:security-check';

    protected $description = 'Memeriksa pengaturan keamanan (jalankan sebelum dan sesudah deploy)';

    private const DEMO_EMAILS = [
        'admin@logitrack.test', 'staff@logitrack.test', 'budi@logitrack.test', 'andi@logitrack.test',
    ];

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    private bool $production = false;

    public function handle(): int
    {
        $this->production = app()->environment('production');

        $this->line('Lingkungan: '.app()->environment()
            .($this->production ? '' : '  (di luar production, pemeriksaan bertanda "production" hanya berupa peringatan)'));
        $this->newLine();

        $this->checkApplication();
        $this->checkSessions();
        $this->checkTransport();
        $this->checkCors();
        $this->checkSecrets();
        $this->checkPlaceholders();
        $this->checkStorage();
        $this->checkAccounts();
        $this->checkRuntime();

        $label = ['ok' => 'OK', 'warn' => 'PERINGATAN', 'fail' => 'GAGAL'];
        $this->table(
            ['Status', 'Pemeriksaan', 'Catatan'],
            array_map(fn (array $r) => [$label[$r[0]], $r[1], $r[2]], $this->rows)
        );

        $fails = 0;
        $warns = 0;
        foreach ($this->rows as [$level, $name, $detail]) {
            if ($level === 'fail') {
                $fails++;
                $this->error("GAGAL: {$name}. {$detail}");
            } elseif ($level === 'warn') {
                $warns++;
                $this->warn("PERINGATAN: {$name}. {$detail}");
            }
        }

        $this->newLine();
        $this->line("Hasil: {$fails} gagal, {$warns} peringatan.");

        return $fails === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  string  $level  fail | warn: tingkat bila TIDAK lolos
     * @param  bool  $productionOnly  true = di luar production hanya menjadi peringatan
     */
    private function check(string $name, bool $pass, string $problem, string $level = 'fail', bool $productionOnly = false): void
    {
        if ($pass) {
            $this->rows[] = ['ok', $name, ''];

            return;
        }

        $effective = ($productionOnly && ! $this->production) ? 'warn' : $level;
        $this->rows[] = [$effective, $name, $problem];
    }

    private function checkApplication(): void
    {
        $this->check(
            'APP_KEY terisi',
            filled(config('app.key')),
            'Kunci enkripsi kosong. Jalankan: php artisan key:generate'
        );

        $this->check(
            'APP_DEBUG mati',
            ! config('app.debug'),
            'APP_DEBUG=true menampilkan jejak galat dan konfigurasi kepada pengunjung.',
            'fail',
            true
        );

        $this->check(
            'APP_URL memakai https',
            str_starts_with((string) config('app.url'), 'https://'),
            'Alamat aplikasi harus https:// di production.',
            'fail',
            true
        );
    }

    private function checkSessions(): void
    {
        $this->check(
            'Cookie sesi hanya lewat HTTPS (SESSION_SECURE_COOKIE)',
            (bool) config('session.secure'),
            'Isi SESSION_SECURE_COOKIE=true agar cookie sesi tidak dikirim lewat HTTP.',
            'fail',
            true
        );

        $this->check(
            'Cookie sesi HttpOnly',
            (bool) config('session.http_only'),
            'SESSION_HTTP_ONLY harus true agar JavaScript tidak dapat membaca cookie sesi.'
        );

        $this->check(
            'Cookie sesi SameSite lax atau strict',
            in_array(config('session.same_site'), ['lax', 'strict'], true),
            'SESSION_SAME_SITE sebaiknya lax atau strict (perlindungan tambahan terhadap CSRF).',
            'warn'
        );
    }

    private function checkTransport(): void
    {
        $this->check(
            'HSTS aktif (SECURITY_HSTS)',
            (bool) config('logitrack.security.hsts'),
            'Aktifkan setelah HTTPS terbukti stabil. Mulai dengan SECURITY_HSTS_MAX_AGE kecil.',
            'warn',
            true
        );

        $csp = (string) config('logitrack.security.csp');
        $this->check(
            'Content-Security-Policy tidak dimatikan',
            $csp !== 'off',
            'SECURITY_CSP=off. Pakai report-only atau enforce.',
            'warn'
        );

        $this->check(
            'Reverb memakai wss (REVERB_CLIENT_SCHEME=https)',
            config('logitrack.realtime.scheme') === 'https',
            'WebSocket tanpa TLS bisa dibaca di jaringan.',
            'warn',
            true
        );

        $trustedProxies = (array) config('logitrack.trusted_proxies', []);

        $this->check(
            'TRUSTED_PROXIES tidak menggunakan wildcard',
            ! in_array('*', $trustedProxies, true),
            'TRUSTED_PROXIES=* mempercayai semua pengirim. Gunakan alamat IP proxy yang spesifik atau kosongkan untuk deployment FastCGI.',
            'fail',
            true
        );
    }

    private function checkCors(): void
    {
        $origins = (array) config('cors.allowed_origins', []);
        $patterns = (array) config('cors.allowed_origins_patterns', []);

        $this->check(
            'CORS tidak terbuka untuk semua asal',
            ! in_array('*', $origins, true),
            'cors.allowed_origins berisi "*". Isi CORS_ALLOWED_ORIGINS dengan alamat dashboard saja.',
            'fail',
            true
        );

        $this->check(
            'CORS localhost dimatikan',
            $patterns === [],
            'CORS_ALLOW_LOCALHOST=true hanya untuk pengembangan.',
            'fail',
            true
        );

        $this->check(
            'CORS tidak mengirim kredensial ke semua asal',
            ! ((bool) config('cors.supports_credentials') && in_array('*', $origins, true)),
            'supports_credentials=true bersama "*" memberi situs mana pun akses ke sesi pengguna.'
        );

        $reverbOrigins = (array) config('reverb.apps.apps.0.allowed_origins', []);
        $this->check(
            'Reverb membatasi asal (REVERB_ALLOWED_ORIGINS)',
            ! in_array('*', $reverbOrigins, true),
            'allowed_origins Reverb masih "*". Isi dengan nama host dashboard.',
            'warn',
            true
        );
    }

    private function checkSecrets(): void
    {
        $connection = (string) config('database.default');

        $this->check(
            'Password database terisi',
            filled(config("database.connections.{$connection}.password")),
            'Database tanpa password.',
            'fail',
            true
        );

        $this->check(
            'Database memakai pengguna khusus aplikasi',
            config("database.connections.{$connection}.username") !== 'postgres',
            'Memakai superuser "postgres". Buat pengguna database dengan hak terbatas.',
            'warn',
            true
        );

        $host = (string) config('database.redis.default.host', '127.0.0.1');
        $loopback = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);

        if (filled(config('database.redis.default.password'))) {
            $this->rows[] = ['ok', 'Redis memakai password', ''];
        } elseif (! $loopback) {
            $this->rows[] = ['fail', 'Redis memakai password', "Redis di {$host} tanpa password dapat diakses siapa pun di jaringan."];
        } else {
            $this->rows[] = ['warn', 'Redis memakai password', 'Redis lokal tanpa password: aman hanya bila port 6379 tertutup dari jaringan dan internet.'];
        }

        $this->check(
            'Kunci rahasia Reverb cukup panjang',
            strlen((string) config('broadcasting.connections.reverb.secret')) >= 20,
            'REVERB_APP_SECRET terlalu pendek. Buat ulang: php artisan reverb:install.',
            'warn',
            true
        );
    }

    private function checkStorage(): void
    {
        $this->check(
            'Foto bukti tidak di disk publik',
            config('logitrack.photo.disk') !== 'public',
            'Disk "public" membuat foto dapat dibuka siapa pun tanpa login.'
        );

        $this->check(
            'Laporan tidak di disk publik',
            config('logitrack.report.disk') !== 'public',
            'Disk "public" membuat laporan dapat dibuka siapa pun tanpa login.'
        );
    }

    private function checkAccounts(): void
    {
        $weak = collect();

        try {
            $weak = User::query()
                ->whereIn('email', self::DEMO_EMAILS)
                ->orWhere('email', 'like', '%@logitrack.test')
                ->get()
                ->filter(function (User $user): bool {
                    try {
                        return Hash::check('password', (string) $user->password);
                    } catch (Throwable) {
                        return false; // algoritma hash lain: bukan password demo
                    }
                });
        } catch (Throwable) {
            // tabel belum ada: dilewati
        }

        $this->check(
            'Tidak ada akun demo dengan password "password"',
            $weak->isEmpty(),
            $weak->pluck('email')->implode(', ').'. Hapus atau ganti password. Di production jangan jalankan DemoDataSeeder.',
            'fail',
            true
        );

        $hasAdmin = false;
        try {
            $hasAdmin = User::role('admin')->where('is_active', true)->exists();
        } catch (Throwable) {
            // peran admin belum ada
        }

        $this->check(
            'Ada admin aktif',
            $hasAdmin,
            'Belum ada admin aktif. Buat dengan: php artisan logitrack:make-admin email@perusahaan.id',
            'fail',
            true
        );
    }

    private function checkRuntime(): void
    {
        $this->check(
            'Antrean bukan "sync"',
            config('queue.default') !== 'sync',
            'QUEUE_CONNECTION=sync menjalankan pekerjaan berat di dalam permintaan pengguna.',
            'warn',
            true
        );

        $this->check(
            'Level log bukan debug',
            config('logging.channels.single.level', 'debug') !== 'debug',
            'LOG_LEVEL=debug menulis banyak detail ke log di production. Pakai warning atau error.',
            'warn',
            true
        );
    }

        private function checkPlaceholders(): void
    {
        $connection = (string) config('database.default');

        $found = array_values(array_filter([
            str_starts_with((string) config("database.connections.{$connection}.password"), 'ISI_') ? 'DB_PASSWORD' : null,
            str_starts_with((string) config('database.redis.default.password'), 'ISI_') ? 'REDIS_PASSWORD' : null,
            str_contains((string) config('app.url'), 'contoh.com') ? 'APP_URL' : null,
        ]));

        $this->check(
            'Tidak ada nilai contoh di .env',
            $found === [],
            implode(', ', $found).' masih berisi nilai contoh dari .env.production.example. Buat .env dengan make-env.sh, jangan menyalin contohnya.',
            'fail',
            true
        );
    }
}