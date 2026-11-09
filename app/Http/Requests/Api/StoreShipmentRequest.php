<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Api\Concerns\DestinationRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShipmentRequest extends FormRequest
{
    use DestinationRules;

    public function authorize(): bool
    {
        return true; // akses dijaga middleware (auth:sanctum, abilities:driver, driver)
    }

    public function rules(): array
    {
        return $this->destinationRules() + [
            'vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->where('type', 'warehouse')->whereNull('deleted_at')],
            'return_to_warehouse' => ['sometimes', 'boolean'],
            'cargo_type' => ['nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'package_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'total_weight_kg' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    public function messages(): array
    {
        return $this->destinationMessages();
    }
}