<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class VehicleController extends Controller
{
    /** Semua kendaraan. Yang tidak tersedia tetap dikirim (Flutter menampilkannya redup). */
    public function index(): JsonResponse
    {
        $vehicles = Vehicle::orderBy('vehicle_code')->get();

        return ApiResponse::success([
            'items' => VehicleResource::collection($vehicles)->resolve(),
        ], 'Daftar kendaraan');
    }
}