<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ShipmentRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreLocationRequest;
use App\Http\Resources\LocationResource;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Services\DriverLocationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DriverLocationController extends Controller
{
    public function __construct(private DriverLocationService $service)
    {
    }

    public function store(StoreLocationRequest $request, Shipment $shipment): JsonResponse
    {
        return $this->respond(
            $this->service->record($request->user()->driver, $shipment, $request->validated())
        );
    }

    /** Alias: server mencari pengiriman yang sedang berjalan milik driver. */
    public function storeForActive(StoreLocationRequest $request): JsonResponse
    {
        $driver = $request->user()->driver;

        $shipment = Shipment::where('driver_id', $driver->id)
            ->whereIn('status', DriverLocationService::trackableValues())
            ->latest()
            ->first();

        if (! $shipment) {
            throw ShipmentRuleException::conflict(
                'Tidak ada pengiriman yang sedang dalam perjalanan.',
                'tracking_not_active',
            );
        }

        return $this->respond($this->service->record($driver, $shipment, $request->validated()));
    }

    /** Histori titik untuk polyline. Urut naik; lanjutkan dengan after_id. */
    public function index(Request $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('view', $shipment);

        $limit = min(max((int) $request->query('limit', 500), 1), 2000);

        $items = DriverLocation::where('shipment_id', $shipment->id)
            ->when($request->query('after_id'), fn ($q, $id) => $q->where('id', '>', (int) $id))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $items->count() > $limit;
        $items = $items->take($limit);

        return ApiResponse::success([
            'items' => LocationResource::collection($items)->resolve(),
            'has_more' => $hasMore,
            'last_id' => $items->last()?->id,
        ], 'Riwayat lokasi');
    }

    private function respond(array $r): JsonResponse
    {
        $payload = [
            'stored' => $r['stored'],
            'reason' => $r['reason'],
            'interval_seconds' => $r['interval_seconds'],
            'server_time' => now()->toIso8601String(),
            'location' => $r['location'] ? (new LocationResource($r['location']))->resolve() : null,
        ];

        if ($r['stored']) {
            return ApiResponse::success($payload, 'Lokasi diterima', 201);
        }

        return ApiResponse::success(
            $payload,
            'Lokasi diabaikan: '.(DriverLocationService::REASONS[$r['reason']] ?? $r['reason'])
        );
    }
}