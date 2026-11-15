<?php

namespace App\Console\Commands;

use App\Jobs\QueueSmokeJob;
use Illuminate\Console\Command;

class QueueTest extends Command
{
    protected $signature = 'logitrack:queue-test
        {--fail : Job sengaja gagal, untuk berlatih membaca failed_jobs}
        {--count=1 : Jumlah job (1-50)}';

    protected $description = 'Mengirim job percobaan ke antrean untuk menguji worker';

    public function handle(): int
    {
        $count = max(1, min(50, (int) $this->option('count')));

        for ($i = 1; $i <= $count; $i++) {
            QueueSmokeJob::dispatch((bool) $this->option('fail'), $i);
        }

        $this->info("{$count} job dikirim ke koneksi '".config('queue.default')."', antrean 'default'.");
        $this->line($this->option('fail')
            ? 'Job akan GAGAL saat dikerjakan. Lihat dengan: php artisan queue:failed'
            : 'Hasilnya tercatat di storage/logs/laravel.log sebagai "queue.smoke".');

        return self::SUCCESS;
    }
}