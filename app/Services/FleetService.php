<?php

namespace App\Services;

use App\Enums\DriverStatus;
use App\Enums\ShipmentStatus;
use App\Enums\DestinationStatus;
use App\Filament\Resources\ShipmentResource;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use Illuminate\Support\Carbon;

class FleetService
{
    private const STATE_LABELS = [
        'late' => 'Terlambat',
        'moving' => 'Dalam Perjalanan',
        'waiting' => 'Menunggu',
        'done' => 'Terkirim',
    ];

    private const ORDER = ['late' => 0, 'moving' => 1, 'waiting' => 2, 'done' => 3];

    public function __construct(private DriverLocationService $locations)
    {
    }

    /** Data peta dan daftar armada. Driver tanpa pengiriman aktif dan tanpa selesai 24 jam terakhir tidak ditampilkan. */
    public function snapshot(): array
    {
        $now = now();

        $active = Shipment::query()
            ->whereNotNull('driver_id')
            ->whereNotIn('status', [
                ShipmentStatus::Completed->value,
                ShipmentStatus::Cancelled->value,
                ShipmentStatus::Draft->value,
            ])
            ->with('destinations')
            ->get()
            ->keyBy('driver_id');

        $doneRecently = Shipment::query()
            ->where('status', ShipmentStatus::Completed->value)
            ->whereNotNull('driver_id')
            ->where('completed_at', '>=', $now->copy()->subDay())
            ->with('destinations')
            ->orderByDesc('completed_at')
            ->get()
            ->unique('driver_id')
            ->keyBy('driver_id');

        $drivers = Driver::query()
            ->with(['user', 'vehicle'])
            ->where('status', '!=', DriverStatus::Inactive->value)
            ->get();

        $items = [];

        foreach ($drivers as $driver) {
                        $activeShipment = $active->get($driver->id);
            $shipment = $activeShipment ?? $doneRecently->get($driver->id);

            if ($shipment === null) {
                continue;
            }

            $isDone = $activeShipment === null;

            $state = match (true) {
                $isDone => 'done',
                $shipment->is_late => 'late',
                in_array($shipment->status, DriverLocationService::TRACKABLE, true) => 'moving',
                default => 'waiting',
            };

            $pos = $this->locations->latestFor($driver);
            [$current, $progress] = $this->progressOf($shipment);

            // Maksimal 500 titik GPS per pengiriman, dari lama ke terbaru.
            $routePoints = DriverLocation::query()
                ->where('shipment_id', $shipment->id)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->limit(500)
                ->get(['latitude', 'longitude', 'recorded_at'])
                ->reverse()
                ->values()
                ->map(fn (DriverLocation $location) => [
                    'lat' => (float) $location->latitude,
                    'lng' => (float) $location->longitude,
                    'recorded_at' => $location->recorded_at?->toIso8601String(),
                ])
                ->all();

            $items[] = [
                'id' => $driver->id,
                'name' => $driver->user?->name ?? $driver->driver_code,
                'plate' => $driver->vehicle?->plate_number ?? '-',
                'state' => $state,
                'state_label' => self::STATE_LABELS[$state],
                'status_label' => $shipment?->status->getLabel(),
                'shipment_number' => $shipment?->shipment_number,
                'shipment_url' => $shipment
                    ? ShipmentResource::getUrl('view', ['record' => $shipment->id], isAbsolute: false, panel: 'admin')
                    : null,
                'destination' => $current?->company_name,
                'destination_lat' => $current?->latitude,
                'destination_lng' => $current?->longitude,
                'heading' => $pos['heading'] ?? null,
                'eta' => $shipment?->eta_at
                    ? $shipment->eta_at->copy()->timezone('Asia/Jakarta')->format('H:i').' WIB'
                    : null,
                'progress' => $progress,
                'lat' => $pos['latitude'] ?? null,
                'lng' => $pos['longitude'] ?? null,
                'speed_kmh' => isset($pos['speed']) ? round($pos['speed'] * 3.6, 1) : null,
                'accuracy' => $pos['accuracy'] ?? null,
                'updated_label' => isset($pos['recorded_at'])
                    ? Carbon::parse($pos['recorded_at'])->locale('id')->diffForHumans()
                    : null,
                'recorded_at' => $pos['recorded_at'] ?? null,
                'route_points' => $routePoints,
                'stale' => $driver->is_stale,
            ];
        }

        usort($items, fn (array $a, array $b) => [self::ORDER[$a['state']], $a['name']] <=> [self::ORDER[$b['state']], $b['name']]);

        return [
            'generated_at' => $now->toIso8601String(),
            'generated_at_label' => $now->copy()->timezone('Asia/Jakarta')->format('H:i:s'),
            'stale_after_seconds' => (int) config('logitrack.driver_stale_after_seconds'),
            'items' => $items,
        ];
    }

       /** @return array{0: ?\App\Models\ShipmentDestination, 1: ?int} tujuan aktif dan persen selesai */
    private function progressOf(?Shipment $shipment): array
    {
        if ($shipment === null || $shipment->destinations->isEmpty()) {
            return [null, null];
        }

        $closed = [DestinationStatus::Completed, DestinationStatus::Skipped];
        $total = $shipment->destinations->count();
        $done = $shipment->destinations->filter(fn ($d) => in_array($d->status, $closed, true))->count();
        $current = $shipment->destinations->first(fn ($d) => ! in_array($d->status, $closed, true));

        return [$current, (int) round($done / $total * 100)];
    }
}