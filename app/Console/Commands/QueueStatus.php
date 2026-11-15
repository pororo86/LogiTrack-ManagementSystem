<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class QueueStatus extends Command
{
    protected $signature = 'logitrack:queue-status';

    protected $description = 'Menampilkan isi antrean Redis dan jumlah job yang gagal';

    public function handle(): int
    {
        $connection = (string) config('queue.default');
        $this->line("Koneksi queue : {$connection}");

        if ($connection !== 'redis') {
            $this->warn('QUEUE_CONNECTION bukan redis, jadi isi antrean tidak ditampilkan di sini.');
        } else {
            try {
                $redis = Redis::connection((string) config('queue.connections.redis.connection', 'default'));

                $rows = [];
                foreach (['high', 'default', 'low'] as $queue) {
                    $rows[] = [
                        $queue,
                        (int) $redis->llen("queues:{$queue}"),
                        (int) $redis->zcard("queues:{$queue}:delayed"),
                        (int) $redis->zcard("queues:{$queue}:reserved"),
                    ];
                }

                $this->table(['Antrean', 'Menunggu', 'Tertunda (backoff)', 'Sedang dikerjakan'], $rows);
            } catch (Throwable $e) {
                $this->error('Redis tidak terjangkau: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        $failed = DB::table('failed_jobs')->count();
        $this->line("Job gagal     : {$failed}");

        if ($failed > 0) {
            $this->line('Lihat dengan: php artisan queue:failed');
            $this->line('Ulangi     : php artisan queue:retry all');
        }

        return self::SUCCESS;
    }
}