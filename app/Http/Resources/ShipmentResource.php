<?php

namespace App\Http\Resources;

use App\Enums\DestinationStatus;
use App\Enums\ShipmentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'shipment_number' => $this->shipment_number,
            'status' => ['value' => $this->status->value, 'label' => $this->status->getLabel()],
            'ui_step' => $this->uiStep(),
            'next_action' => $this->nextAction(),
            'display_status' => $this->display_status,
            'company_name' => $this->company_name,
            'is_late' => $this->is_late,
            'return_to_warehouse' => $this->return_to_warehouse,
            'cargo_type' => $this->cargo_type,
            'package_count' => $this->package_count,
            'total_weight_kg' => $this->total_weight_kg !== null ? (float) $this->total_weight_kg : null,
            'eta_at' => $this->eta_at?->toIso8601String(),
            'start_time' => $this->start_time?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver ? [
                'id' => $this->driver->id,
                'driver_code' => $this->driver->driver_code,
                'name' => $this->driver->user?->name,
            ] : null),
            'vehicle' => $this->whenLoaded('vehicle', fn () => $this->vehicle
                ? (new VehicleResource($this->vehicle))->resolve()
                : null),
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse
                ? (new CompanyResource($this->warehouse))->resolve()
                : null),
        ];

        if ($this->relationLoaded('destinations')) {
            $items = $this->destinations;
            $total = $items->count();
            $done = $items->filter(fn ($d) => in_array($d->status, [DestinationStatus::Completed, DestinationStatus::Skipped], true))->count();
            $current = $items->first(fn ($d) => ! in_array($d->status, [DestinationStatus::Completed, DestinationStatus::Skipped], true));

            $data['destinations'] = DestinationResource::collection($items)->resolve();
            $data['destination_count'] = $total;
            $data['current_destination_id'] = $current?->id;
            $data['progress'] = [
                'done' => $done,
                'total' => $total,
                'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
            ];
        }

        return $data;
    }

    private function uiStep(): int
    {
        return match ($this->status) {
            ShipmentStatus::Draft, ShipmentStatus::Assigned, ShipmentStatus::ReadyForLoading => 1,
            ShipmentStatus::Loading, ShipmentStatus::Loaded => 2,
            ShipmentStatus::InTransit, ShipmentStatus::Arrived => 3,
            default => 4,
        };
    }

        /** Tahap berikutnya yang diharapkan server. Dipakai Flutter untuk melanjutkan layar. */
    private function nextAction(): ?string
    {
        return match ($this->status) {
            ShipmentStatus::Draft => 'claim',
            ShipmentStatus::Assigned => 'ready_to_ship',
            ShipmentStatus::ReadyForLoading, ShipmentStatus::Loading => 'loaded',
            ShipmentStatus::Loaded => 'start',
            ShipmentStatus::InTransit => 'arrived',
            ShipmentStatus::Arrived, ShipmentStatus::Unloading => 'unloaded',
            ShipmentStatus::Unloaded, ShipmentStatus::NextDestination => 'choose_next',
            ShipmentStatus::Warehouse => 'warehouse',
            default => null,
        };
    }
}