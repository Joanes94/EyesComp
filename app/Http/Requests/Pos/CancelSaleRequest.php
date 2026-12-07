<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class CancelSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sales.cancel');
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => "Le motif d'annulation est obligatoire.",
            'reason.min' => 'Veuillez préciser un motif d’annulation d’au moins 3 caractères.',
        ];
    }
}
