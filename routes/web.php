<?php

use App\Http\Controllers\Admin\FleetController;
use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\Admin\ValidationPhotoController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/media/validation-photos/{photo}', [ValidationPhotoController::class, 'show'])
    ->name('media.validation-photo');

Route::get('/monitoring/fleet.json', [FleetController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('monitoring.fleet');

Route::get('/reports/export', ReportExportController::class)
    ->middleware('throttle:10,1')
    ->name('reports.export');
