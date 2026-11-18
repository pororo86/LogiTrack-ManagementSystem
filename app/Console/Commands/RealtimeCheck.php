<?php

namespace App\Console\Commands;

use App\Events\RealtimePing;
use Illuminate\Console\Command;
use Throwable;

class RealtimeCheck extends Command
{
    protected $signature = 'logitrack:realtime-check {--ping : Kirim satu event percobaan ke Reverb}';

    protected $description = 'Memeriksa pengaturan Reverb dan apakah servernya terjangkau';

    public function handle(): int
    {
        $connection = (string) config('broadcasting.default');
        $reverb = (array) config('broadcasting.connections.reverb');
        $options = (array) ($reverb['options'] ?? []);
        $client = (array) config('logitrack.realtime');

        $host = (string) ($options['host'] ?? '127.0.0.1');
        $port = (int) ($options['port'] ?? 8080);

        $problems = [];
        if ($connection !== 'reverb') {
            $problems[] = "BROADCAST_CONNECTION bukan reverb (nilai sekarang: {$connection}).";
        }
        foreach (['app_id' => 'REVERB_APP_ID', 'key' => 'REVERB_APP_KEY', 'secret' => 'REVERB_APP_SECRET'] as $key => $env) {
            if (blank($reverb[$key] ?? null)) {
                $problems[] = "{$env} kosong.";
            }
        }
        if (! ($client['enabled'] ?? false)) {
            $problems[] = 'REALTIME_ENABLED=false: siaran dimatikan.';
        }

        $this->table(['Pengaturan', 'Nilai'], [
            ['BROADCAST_CONNECTION', $connection],
            ['Server PHP ke Reverb', ($options['scheme'] ?? 'http')."://{$host}:{$port}"],
            ['Browser ke Reverb', ($client['scheme'] ?? 'http').'://'.($client['host'] ?? '?').':'.($client['port'] ?? '?')],
            ['REVERB_APP_ID', (string) ($reverb['app_id'] ?? '(kosong)')],
            ['REVERB_APP_KEY', (string) ($reverb['key'] ?? '(kosong)')],
            ['REVERB_APP_SECRET', filled($reverb['secret'] ?? null) ? '(terisi, disembunyikan)' : '(kosong)'],
        ]);

        $socket = @fsockopen($host, $port, $errno, $errstr, 1.5);
        if ($socket === false) {
            $problems[] = "Server Reverb tidak terjangkau di {$host}:{$port} ({$errstr}). Jalankan: php artisan reverb:start --debug";
        } else {
            fclose($socket);
            $this->info("Server Reverb terjangkau di {$host}:{$port}.");
        }

        if ($this->option('ping') && $problems === []) {
            try {
                event(new RealtimePing(['message' => 'ping dari logitrack:realtime-check', 'at' => now()->toIso8601String()]));
                $this->info('Event percobaan dikirim ke saluran private-fleet dan private-shipments.');
                $this->line('Terminal Reverb (dengan --debug) harus menampilkannya.');
            } catch (Throwable $e) {
                $problems[] = 'Pengiriman event gagal: '.$e->getMessage();
            }
        }

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}