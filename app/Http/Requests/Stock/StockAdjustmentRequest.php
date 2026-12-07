<?php

namespace App\Http\Requests\Stock;

use App\Services\StockService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('stock.adjust');
    }

    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'not_in:0'],
            'direction' => ['nullable', 'string', 'in:in,out'], // in: entrée (+), out: sortie (-)
            'reason' => ['required', 'string', Rule::in(array_keys(StockService::VALID_ADJUSTMENT_REASONS))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.required' => 'La boutique est requise.',
            'product_id.required' => 'Le produit est requis.',
            'quantity.required' => 'La quantité d’ajustement est requise.',
            'quantity.not_in' => 'La quantité ne peut pas être égale à 0.',
            'reason.required' => 'Le motif d’ajustement est obligatoire (casse, vol, perte, etc.).',
            'reason.in' => 'Le motif sélectionné est invalide.',
        ];
    }

    /**
     * Calculer la quantité signée (+ pour entrée, - pour sortie).
     */
    public function getSignedQuantity(): int
    {
        $rawQty = (int) $this->input('quantity');
        $direction = $this->input('direction');

        if ($direction === 'out') {
            return -abs($rawQty);
        }

        if ($direction === 'in') {
            return abs($rawQty);
        }

        // Si aucune direction n'est passée, on respecte le signe saisi
        return $rawQty;
    }
}
