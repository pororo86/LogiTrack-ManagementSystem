<?php

namespace App\Http\Controllers\Api;

use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ClaimShipmentRequest;
use App\Http\Requests\Api\StoreShipmentRequest;
use App\Http\Requests\Api\UpdateShipmentRequest;
use App\Http\Resources\ShipmentResource;
use App\Models\Shipment;
use App\Services\ShipmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShipmentController extends Controller
{
    private const FINAL = [ShipmentStatus::Completed->value, ShipmentStatus::Cancelled->value];

    public function __construct(private ShipmentService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Shipment::query()
            ->where('driver_id', $request->user()->driver->id)
            ->with(['vehicle', 'destinations'])
            ->latest()
            ->latest('id');

        match ($request->query('scope')) {
            'active' => $query->whereNotIn('status', self::FINAL),
            'history' => $query->whereIn('status', self::FINAL),
            default => null,
        };

        // Label Riwayat Flutter: Selesai / Berjalan / Terlambat / Gagal
        if ($label = $request->query('display_status')) {
            $query->displayStatus((string) $label);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $term = '%'.mb_strtolower(addcslashes($search, '%_\\')).'%';
            $query->whereRaw('LOWER(shipment_number) LIKE ?', [$term]);
        }

        $paginator = $query->paginate(min(max((int) $request->query('per_page', 15), 1), 50));

        return ApiResponse::success([
            'items' => ShipmentResource::collection($paginator->items())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ], 'Daftar pengiriman');
    }

    public function active(Request $request): JsonResponse
    {
        $shipment = Shipment::query()
            ->where('driver_id', $request->user()->driver->id)
            ->whereNotIn('status', self::FINAL)
            ->with(ShipmentService::DETAIL)
            ->latest()
            ->first();

        return ApiResponse::success([
            'shipment' => $shipment ? (new ShipmentResource($shipment))->resolve() : null,
        ], $shipment ? 'Pengiriman aktif' : 'Tidak ada pengiriman aktif');
    }

        /** Pengiriman buatan admin yang belum diambil driver mana pun. */
    public function available(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = Shipment::query()
            ->where('status', ShipmentStatus::Draft->value)
            ->whereNull('driver_id')
            ->whereHas('destinations')
            ->with('destinations')
            ->latest()
            ->latest('id');

        if ($search !== '') {
            $term = '%'.mb_strtolower(addcslashes($search, '%_\\')).'%';

            $query->where(fn ($q) => $q
                ->whereRaw('LOWER(shipment_number) LIKE ?', [$term])
                ->orWhereHas('destinations', fn ($d) => $d->whereRaw('LOWER(company_name) LIKE ?', [$term])));
        }

        $hasActive = Shipment::where('driver_id', $request->user()->driver->id)
            ->whereNotIn('status', self::FINAL)
            ->exists();

        return ApiResponse::success([
            'items' => ShipmentResource::collection($query->limit(50)->get())->resolve(),
            'has_active' => $hasActive,
        ], 'Pengiriman yang tersedia');
    }

    public function show(Shipment $shipment): JsonResponse
    {
        Gate::authorize('view', $shipment);

        return ApiResponse::success(
            new ShipmentResource($shipment->load(ShipmentService::DETAIL)),
            'Detail pengiriman'
        );
    }

    public function store(StoreShipmentRequest $request): JsonResponse
    {
        $shipment = $this->service->createForDriver($request->user(), $request->validated());

        return ApiResponse::success(new ShipmentResource($shipment), 'Pengiriman berhasil dibuat', 201);
    }

    public function update(UpdateShipmentRequest $request, Shipment $shipment): JsonResponse
    {
        Gate::authorize('update', $shipment);

        $shipment = $this->service->update($shipment, $request->user(), $request->validated());

        return ApiResponse::success(new ShipmentResource($shipment), 'Pengiriman diperbarui');
    }

    public function claim(ClaimShipmentRequest $request): JsonResponse
    {
        $shipment = $this->service->claim(
            $request->user(),
            $request->validated('shipment_number'),
            $request->validated('vehicle_id'),
        );

        return ApiResponse::success(new ShipmentResource($shipment), 'Pengiriman berhasil diambil');
    }
}