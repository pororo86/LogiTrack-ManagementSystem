<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreDestinationsRequest;
use App\Http\Resources\DestinationResource;
use App\Models\Shipment;
use App\Services\ShipmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ShipmentDestinationController extends Controller
{
    public function __construct(private ShipmentService $service)
    {
    }

    public function index(Shipment $shipment): JsonResponse
    {
        Gate::authorize('view', $shipment);

        return ApiResponse::success([
            'items' => DestinationResource::collection($shipment->destinations)->resolve(),
        ], 'Daftar tujuan');
    }

    public function store(StoreDestinationsRequest $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('update', $shipment);

        $shipment = $this->service->addDestinations($shipment, $request->user(), $request->validated('destinations'));

        return ApiResponse::success([
            'items' => DestinationResource::collection($shipment->destinations)->resolve(),
        ], 'Tujuan ditambahkan', 201);
    }
}