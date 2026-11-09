<?php

namespace App\Http\Requests\Api\Concerns;

use Illuminate\Validation\Rule;

trait DestinationRules
{
    protected function destinationRules(): array
    {
        return [
            'destinations' => ['required', 'array', 'min:1', 'max:20'],
            // Tujuan dari master perusahaan...
            'destinations.*.company_id' => [
                'nullable', 'integer',
                Rule::exists('companies', 'id')->where('type', 'customer')->whereNull('deleted_at'),
            ],
            // ...atau titik yang dipilih manual di peta.
            'destinations.*.company_name' => ['required_without:destinations.*.company_id', 'nullable', 'string', 'max:255'],
            'destinations.*.address' => ['nullable', 'string', 'max:500'],
            'destinations.*.city' => ['nullable', 'string', 'max:100'],
            'destinations.*.latitude' => ['required_without:destinations.*.company_id', 'nullable', 'numeric', 'between:-90,90'],
            'destinations.*.longitude' => ['required_without:destinations.*.company_id', 'nullable', 'numeric', 'between:-180,180'],
            'destinations.*.validation_radius' => ['nullable', 'integer', 'between:50,500'],
        ];
    }

    protected function destinationMessages(): array
    {
        return [
            'destinations.required' => 'Minimal satu tujuan pengiriman.',
            'destinations.min' => 'Minimal satu tujuan pengiriman.',
            'destinations.*.company_name.required_without' => 'Nama tujuan wajib diisi.',
            'destinations.*.latitude.required_without' => 'Titik lokasi tujuan wajib dipilih.',
            'destinations.*.longitude.required_without' => 'Titik lokasi tujuan wajib dipilih.',
            'destinations.*.validation_radius.between' => 'Radius validasi harus antara 50 dan 500 meter.',
        ];
    }
}