<?php

namespace App\Http\Controllers\Api;

use App\Enums\DestinationStatus;
use App\Exceptions\RouteUnavailableException;
use App\Http\Controllers\Controller;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Services\RouteService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShipmentRouteController extends Controller
{
    public function __construct(private RouteService $routes)
    {
    }

    /**
     * Rute jalan + rekomendasi dari posisi driver ke tujuan berikutnya.
     * Query opsional: destination_id | to_lat + to_lng, from_lat + from_lng (default: titik GPS terakhir), alternatives (default true).
     */
    public function show(Request $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('view', $shipment);

        $data = $request->validate([
            'destination_id' => ['nullable', 'integer'],
            'from_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:from_lng'],
            'from_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:from_lat'],
            'to_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:to_lng'],
            'to_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:to_lat'],
            'alternatives' => ['nullable', 'boolean'],
        ]);

        // Tujuan eksplisit (mis. gudang tujuan akhir), atau tujuan berikutnya milik pengiriman ini.
        $destinationId = null;
        if (isset($data['to_lat'])) {
            $to = [(float) $data['to_lat'], (float) $data['to_lng']];
        } else {
            $destinations = $shipment->destinations();
            $destination = isset($data['destination_id'])
                ? $destinations->whereKey($data['destination_id'])->first()
                : $destinations
                    ->whereIn('status', [DestinationStatus::Pending, DestinationStatus::Arrived, DestinationStatus::Unloading])
                    ->first();

            if (! $destination) {
                return ApiResponse::error('Tidak ada tujuan yang perlu dirutekan.', ['reason' => 'no_destination'], 404);
            }

            $destinationId = $destination->id;
            $to = [$destination->latitude, $destination->longitude];
        }

        if (isset($data['from_lat'])) {
            $from = [(float) $data['from_lat'], (float) $data['from_lng']];
        } else {
            $last = DriverLocation::where('shipment_id', $shipment->id)->latest('id')->first();
            if (! $last) {
                return ApiResponse::error('Posisi driver belum tersedia.', ['reason' => 'no_driver_position'], 409);
            }
            $from = [$last->latitude, $last->longitude];
        }

        try {
            $routes = $this->routes->route(
                $from[0], $from[1],
                $to[0], $to[1],
                $request->boolean('alternatives', true),
            );
        } catch (RouteUnavailableException $e) {
            return ApiResponse::error($e->getMessage(), ['reason' => 'route_unavailable'], 503);
        }

        if (! $routes) {
            return ApiResponse::error('Rute jalan tidak ditemukan.', ['reason' => 'route_not_found'], 404);
        }

        return ApiResponse::success([
            'destination_id' => $destinationId,
            'from' => ['latitude' => $from[0], 'longitude' => $from[1]],
            'to' => ['latitude' => $to[0], 'longitude' => $to[1]],
            'routes' => $routes,
        ], 'Rute perjalanan');
    }
}
