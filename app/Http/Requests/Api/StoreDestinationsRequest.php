<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Api\Concerns\DestinationRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreDestinationsRequest extends FormRequest
{
    use DestinationRules;

    public function authorize(): bool
    {
        return true; // dijaga ShipmentPolicy di controller
    }

    public function rules(): array
    {
        return $this->destinationRules();
    }

    public function messages(): array
    {
        return $this->destinationMessages();
    }
}