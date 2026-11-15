<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Throwable;

class RedisCheck extends Command
{
    protected $signature = 'logitrack:redis-check';

    protected $description = 'Memeriksa koneksi Redis serta pengaturan cache, session, dan queue';

    public function handle(): int
    {
        $this->line('Klien Redis   : '.config('database.redis.client'));
        $this->line('Alamat        : '.config('database.redis.default.host').':'.config('database.redis.default.port'));

        try {
            $default = Redis::connection('default');

            $started = microtime(true);
            $default->ping();
            $latency = round((microtime(true) - $started) * 1000, 2);

            // phpredis mengembalikan array datar, predis mengembalikan array per bagian.
            $info = $default->info();
            $version = $info['redis_version'] ?? ($info['Server']['redis_version'] ?? 'tidak diketahui');
            $memory = $info['used_memory_human'] ?? ($info['Memory']['used_memory_human'] ?? 'tidak diketahui');

            $dbDefault = $default->dbsize();
            $dbCache = Redis::connection('cache')->dbsize();
        } catch (Throwable $e) {
            $this->error('Redis TIDAK terhubung: '.$e->getMessage());
            $this->line('Pastikan server Redis menyala dan REDIS_HOST / REDIS_PORT / REDIS_CLIENT di .env benar.');

            return self::FAILURE;
        }

        $this->info("Terhubung     : ya (Redis {$version}, {$latency} ms, memori terpakai {$memory})");
        $this->line("Isi DB 0      : {$dbDefault} kunci (default: sesi, nanti queue)");
        $this->line("Isi DB 1      : {$dbCache} kunci (cache)");

        // Uji tulis, baca, hapus lewat cache Redis.
        $key = 'logitrack:redis-check:'.uniqid();
        $store = Cache::store('redis');
        $store->put($key, 'ok', 10);
        $roundTrip = $store->get($key) === 'ok';
        $store->forget($key);

        $sessionOk = config('session.driver') !== 'redis' || config('session.connection') === 'default';

        $this->newLine();
        $this->table(['Komponen', 'Nilai saat ini', 'Status'], [
            ['Tulis/baca cache Redis', $roundTrip ? 'berhasil' : 'GAGAL', $roundTrip ? 'OK' : 'Periksa Redis'],
            ['Cache bawaan', (string) config('cache.default'), config('cache.default') === 'redis' ? 'OK' : 'Ubah CACHE_STORE=redis'],
            ['Driver session', (string) config('session.driver'), config('session.driver') === 'redis' ? 'OK' : 'Ubah SESSION_DRIVER=redis'],
            ['Koneksi session', (string) (config('session.connection') ?? '(bawaan)'), $sessionOk ? 'OK' : 'Set SESSION_CONNECTION=default'],
            ['Queue', (string) config('queue.default'), config('queue.default') === 'redis' ? 'OK' : 'Dipindah di fase Queue'],
        ]);

        return $roundTrip ? self::SUCCESS : self::FAILURE;
    }
}