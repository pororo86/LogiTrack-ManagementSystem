<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daftar job gagal tidak menumpuk selamanya: simpan 7 hari.
Schedule::command('queue:prune-failed --hours=168')->daily();