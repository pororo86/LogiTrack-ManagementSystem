<?php

use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\ShipmentDestinationController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ShipmentFlowController;
use App\Http\Controllers\Api\ShipmentValidationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\DriverLocationController;
use App\Http\Controllers\Api\ShipmentRouteController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

// Cek koneksi dari Flutter (tanpa login)
Route::get('/ping', fn () => ApiResponse::success([
    'app' => config('app.name'),
    'time' => now()->toIso8601String(),
], 'LogiTrack API aktif'));

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
});

// Rute khusus driver (shipment, validasi, lokasi) ditambahkan di B3 dst:
Route::middleware(['auth:sanctum', 'abilities:driver', 'driver', 'throttle:api'])->group(function () {
    Route::get('/companies', [CompanyController::class, 'index']);
    Route::get('/vehicles', [VehicleController::class, 'index']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
    Route::put('/me/password', [AuthController::class, 'changePassword'])
        ->middleware('throttle:5,1,change-password');
    Route::get('/reports/summary', [ReportController::class, 'summary']);

    Route::get('/shipments/active', [ShipmentController::class, 'active']);
    Route::get('/shipments/available', [ShipmentController::class, 'available']);
    Route::post('/shipments/claim', [ShipmentController::class, 'claim']);
    Route::get('/shipments', [ShipmentController::class, 'index']);
    Route::post('/shipments', [ShipmentController::class, 'store']);
    Route::get('/shipments/{shipment}', [ShipmentController::class, 'show']);
    Route::put('/shipments/{shipment}', [ShipmentController::class, 'update']);

    Route::get('/shipments/{shipment}/destinations', [ShipmentDestinationController::class, 'index']);
    Route::post('/shipments/{shipment}/destinations', [ShipmentDestinationController::class, 'store']);
    Route::post('/shipments/{shipment}/validations', [ShipmentValidationController::class, 'store'])
        ->middleware('throttle:uploads');
    Route::post('/shipments/{shipment}/start', [ShipmentFlowController::class, 'start']);
    Route::post('/shipments/{shipment}/complete', [ShipmentFlowController::class, 'complete']);

    Route::post('/driver/location', [DriverLocationController::class, 'storeForActive']);
    Route::post('/shipments/{shipment}/locations', [DriverLocationController::class, 'store']);
    Route::get('/shipments/{shipment}/locations', [DriverLocationController::class, 'index']);
    Route::get('/shipments/{shipment}/route', [ShipmentRouteController::class, 'show'])
        ->middleware('throttle:30,1,route');
});
// Route::middleware(['auth:sanctum', 'abilities:driver', 'throttle:api'])->group(...)