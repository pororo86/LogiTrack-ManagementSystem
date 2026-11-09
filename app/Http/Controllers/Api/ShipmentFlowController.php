<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Services\ShipmentValidationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShipmentFlowController extends Controller
{
    public function __construct(private ShipmentValidationService $service)
    {
    }

    public function start(Request $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('operate', $shipment);

        return ApiResponse::success(
            new ShipmentResource($this->service->start($shipment, $request->user())),
            'Perjalanan dimulai'
        );
    }

    public function complete(Request $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('operate', $shipment);

        return ApiResponse::success(
            new ShipmentResource($this->service->complete($shipment, $request->user())),
            'Pengiriman selesai'
        );
    }
}