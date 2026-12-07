<?php

namespace App\Http\Requests\Stock;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInventoryLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('stock.inventory');
    }

    public function rules(): array
    {
        return [
            'counted_quantity' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'counted_quantity.required' => 'La quantité réelle comptée est obligatoire.',
            'counted_quantity.integer' => 'La quantité doit être un nombre entier.',
            'counted_quantity.min' => 'La quantité comptée ne peut pas être négative.',
        ];
    }
}
