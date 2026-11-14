<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreValidationRequest;
use App\Http\Resources\ShipmentResource;
use App\Http\Resources\ValidationResource;
use App\Models\Shipment;
use App\Services\ShipmentService;
use App\Services\ShipmentValidationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ShipmentValidationController extends Controller
{
    public function __construct(private ShipmentValidationService $service)
    {
    }

    public function store(StoreValidationRequest $request, Shipment $shipment): JsonResponse
    {
        $validation = $this->service->submit(
            $shipment,
            $request->user(),
            $request->validated(),
            $request->file('photo'),
        );

        // Kiriman ulang dari antrean offline: sudah tercatat, tidak diproses lagi.
        $replay = ! $validation->wasRecentlyCreated;

        $shipment->refresh()->load(ShipmentService::DETAIL);

        return ApiResponse::success([
            'validation' => (new ValidationResource($validation))->resolve(),
            'shipment' => (new ShipmentResource($shipment))->resolve(),
        ], $replay ? 'Validasi sudah tercatat sebelumnya' : 'Validasi berhasil disimpan', $replay ? 200 : 201);
    }
}