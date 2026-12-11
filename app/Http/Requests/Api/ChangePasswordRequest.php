<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255'],
            'password' => [
                'bail', 'required', 'string', 'confirmed', 'different:current_password',
                'min:10', 'max:255', 'regex:/\pL/u', 'regex:/[0-9]/',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
            'password.min' => 'Password baru minimal 10 karakter.',
            'password.max' => 'Password baru terlalu panjang.',
            'password.regex' => 'Password baru harus mengandung huruf dan angka.',
        ];
    }
}