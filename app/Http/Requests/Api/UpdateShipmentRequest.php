<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // dijaga ShipmentPolicy di controller
    }

    public function rules(): array
    {
        return [
            'vehicle_id' => ['sometimes', 'nullable', 'integer', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
            'warehouse_id' => ['sometimes', 'nullable', 'integer', Rule::exists('companies', 'id')->where('type', 'warehouse')->whereNull('deleted_at')],
            'return_to_warehouse' => ['sometimes', 'boolean'],
            'cargo_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'package_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'total_weight_kg' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }
}