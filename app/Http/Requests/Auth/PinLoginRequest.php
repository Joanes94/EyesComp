<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class PinLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'store_code' => ['nullable', 'string', 'max:50'],
            'login' => ['nullable', 'string', 'max:255'],
            'pin_code' => ['required', 'string', 'digits_between:4,6'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->filled('store_id') && ! $this->filled('store_code') && ! $this->filled('login')) {
                $validator->errors()->add('login', 'Veuillez indiquer votre e-mail, téléphone ou code boutique.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'store_id.exists' => 'La boutique sélectionnée est invalide.',
            'pin_code.required' => 'Le code PIN est obligatoire.',
            'pin_code.digits_between' => 'Le code PIN doit comporter entre 4 et 6 chiffres.',
        ];
    }
}
