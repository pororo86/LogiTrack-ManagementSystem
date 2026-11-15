<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Job latihan: memeriksa worker berjalan, dan berlatih membaca failed_jobs. */
class QueueSmokeJob implements ShouldQueue
{
    use Queueable;

    /** Satu kali coba: bila gagal langsung masuk failed_jobs. */
    public int $tries = 1;

    public function __construct(public bool $shouldFail = false, public int $number = 1)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        if ($this->shouldFail) {
            throw new RuntimeException("Job percobaan sengaja gagal (nomor {$this->number}).");
        }

        Log::info('queue.smoke', ['number' => $this->number, 'pid' => getmypid()]);
    }
}