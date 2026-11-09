<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'roles' => $this->getRoleNames()->values(),
            'driver' => $this->whenLoaded('driver', fn () => $this->driver ? [
                'id' => $this->driver->id,
                'driver_code' => $this->driver->driver_code,
                'company_name' => $this->driver->company_name,
                'status' => $this->driver->status->value,
                'vehicle' => $this->driver->vehicle
                    ? (new VehicleResource($this->driver->vehicle))->resolve()
                    : null,
            ] : null),
        ];
    }
}