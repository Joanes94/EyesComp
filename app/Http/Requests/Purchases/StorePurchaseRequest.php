<?php

namespace App\Http\Requests\Purchases;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('purchases.create');
    }

    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'integer', 'min:0'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            'paid_amount' => ['nullable', 'integer', 'min:0'],
            'payment_method' => ['nullable', 'string', 'in:cash,bank_transfer,momo,credit'],
            'status' => ['nullable', 'string', 'in:ordered,received'],
            'delivery_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.required' => 'La boutique destinataire est obligatoire.',
            'supplier_id.required' => 'Le fournisseur est obligatoire.',
            'items.required' => 'Veuillez ajouter au moins un produit à la commande.',
            'items.min' => 'Veuillez ajouter au moins un produit à la commande.',
        ];
    }
}
