<?php

namespace App\Http\Resources;

use App\Enums\VehicleStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $ownId = $request->user()?->driver?->vehicle_id;

        return [
            'id' => $this->id,
            'vehicle_code' => $this->vehicle_code,
            'name' => $this->name,
            'brand' => $this->brand,
            'model' => $this->model,
            'plate_number' => $this->plate_number,
            'type' => $this->type,
            'capacity_kg' => $this->capacity_kg,
            'capacity_label' => $this->capacity_label,
            'status' => ['value' => $this->status->value, 'label' => $this->status->getLabel()],
            // Siap dipakai, atau kendaraan milik driver sendiri.
            'available' => $this->status === VehicleStatus::Ready || $this->id === $ownId,
        ];
    }
}