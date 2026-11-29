<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

class ProxyCheck extends Command
{
    protected $signature = 'logitrack:proxy-check {--host=localhost:8443 : Alamat seperti yang dilihat peramban}';

    protected $description = 'Menyimulasikan permintaan dari Nginx dan menunjukkan apakah Laravel membuat alamat https';

    public function handle(): int
    {
        $host = (string) $this->option('host');
        $port = str_contains($host, ':') ? substr($host, strrpos($host, ':') + 1) : '443';

        $trusted = (array) config('logitrack.trusted_proxies', []);
        $this->line('APP_URL         : '.config('app.url'));
        $this->line('TRUSTED_PROXIES : '.($trusted === [] ? '(kosong)' : implode(', ', $trusted)));
        $this->newLine();

        $request = Request::create("http://{$host}/admin", 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_HOST' => $host,
            'HTTP_X_FORWARDED_HOST' => $host,
            'HTTP_X_FORWARDED_PORT' => $port,
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
        ]);

        /** @var Kernel $kernel */
        $kernel = app(Kernel::class);
        $response = $kernel->handle($request);
        $location = (string) $response->headers->get('Location');
        $kernel->terminate($request, $response);

        $this->table(['Pemeriksaan', 'Hasil', 'Seharusnya'], [
            ['Status jawaban', $response->getStatusCode(), '302'],
            ['Location', $location ?: '(tidak ada)', "https://{$host}/admin/login"],
            ['isSecure()', $request->isSecure() ? 'ya' : 'tidak', 'ya (bila proksi dipercaya)'],
            ['Alamat klien', (string) $request->ip(), '203.0.113.7 (bila proksi dipercaya)'],
        ]);

        $linksOk = str_starts_with($location, 'https://');
        $trustOk = $request->isSecure() && $request->ip() === '203.0.113.7';

        if (! $linksOk) {
            $this->error('Alamat pengalihan masih http. Periksa APP_URL (harus https://...) dan TRUSTED_PROXIES.');
        } elseif (! $trustOk) {
            $this->warn('Tautan sudah https (dari APP_URL), tetapi proksi belum dipercaya: alamat IP klien dan HSTS belum benar. Periksa TRUSTED_PROXIES.');
        } else {
            $this->info('Tautan https dan proksi dipercaya.');
        }

        return $linksOk ? self::SUCCESS : self::FAILURE;
    }
}