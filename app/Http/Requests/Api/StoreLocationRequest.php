<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Rute /driver/location tidak punya {shipment}; rute /shipments/{id}/locations punya.
        $shipment = $this->route('shipment');

        return $shipment === null || $this->user()->can('operate', $shipment);
    }

    /** Beberapa perangkat mengirim -1 untuk "tidak tersedia". Ubah jadi null. */
    protected function prepareForValidation(): void
    {
        foreach (['speed', 'heading'] as $field) {
            if (is_numeric($this->input($field)) && (float) $this->input($field) < 0) {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0', 'max:100000'],
            'speed' => ['nullable', 'numeric', 'max:100'],       // m/s
            'heading' => ['nullable', 'numeric', 'max:360'],
            'recorded_at' => ['required', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Koordinat GPS (latitude) wajib ada.',
            'longitude.required' => 'Koordinat GPS (longitude) wajib ada.',
            'accuracy.required' => 'Akurasi GPS wajib ada.',
            'recorded_at.required' => 'Waktu pengambilan lokasi wajib diisi.',
            'recorded_at.date' => 'Format waktu tidak valid.',
        ];
    }
}