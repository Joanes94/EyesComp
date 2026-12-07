<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class ProcessSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sales.create');
    }

    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'integer', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'integer', 'min:0'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            'payment_method' => ['required', 'string', 'in:cash,momo_mtn,momo_moov,momo_wave,momo_celtiis,card,credit,mixed'],
            'paid_amount' => ['required', 'integer', 'min:0'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'split_payments' => ['nullable', 'array'],
            'split_payments.*.method' => ['required_with:split_payments', 'string'],
            'split_payments.*.amount' => ['required_with:split_payments', 'integer', 'min:1'],
            'split_payments.*.reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Le panier ne peut pas être vide.',
            'items.min' => 'Ajoutez au moins un produit au panier.',
            'payment_method.required' => 'Le mode de règlement est requis.',
            'paid_amount.required' => 'Le montant perçu est requis.',
        ];
    }
}
