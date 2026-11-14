<?php

namespace App\Http\Requests\Api;

use App\Enums\ValidationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreValidationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 403 dijawab sebelum validasi lain dijalankan.
        return $this->user()->can('operate', $this->route('shipment'));
    }

    public function rules(): array
    {
        $type = ValidationType::tryFrom((string) $this->input('validation_type'));
        $photoRequired = $type?->photoRequired() ?? true;

        return [
            'validation_type' => ['required', Rule::enum(ValidationType::class)],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0', 'max:100000'],
            'captured_at' => ['required', 'date'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'next_step' => [
                Rule::requiredIf($type === ValidationType::Departure),
                'nullable',
                Rule::in(['next_destination', 'warehouse']),
            ],
            'photo' => [
                $photoRequired ? 'required' : 'nullable',
                'file', 'image', 'mimes:jpg,jpeg,png',
                'max:'.config('logitrack.photo.max_kb'),
            ],
            'client_uuid' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-]+$/'],
            'queued' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'validation_type.required' => 'Jenis validasi wajib diisi.',
            'validation_type.enum' => 'Jenis validasi tidak dikenal.',
            'latitude.required' => 'Koordinat GPS (latitude) wajib ada.',
            'longitude.required' => 'Koordinat GPS (longitude) wajib ada.',
            'accuracy.required' => 'Akurasi GPS wajib ada.',
            'captured_at.required' => 'Waktu pengambilan wajib diisi.',
            'captured_at.date' => 'Format waktu pengambilan tidak valid.',
            'next_step.required' => 'Pilihan langkah berikutnya wajib diisi.',
            'next_step.in' => 'Pilihan langkah berikutnya harus next_destination atau warehouse.',
            'photo.required' => 'Foto wajib diambil.',
            'photo.uploaded' => 'Foto gagal diunggah. Periksa koneksi lalu coba lagi.',
            'photo.image' => 'File harus berupa foto.',
            'photo.mimes' => 'Foto harus berformat JPG atau PNG.',
            'photo.max' => 'Ukuran foto terlalu besar (maksimal '.(config('logitrack.photo.max_kb') / 1024).' MB).',
        ];
    }
}