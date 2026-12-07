<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class CloseCashSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('cash_session.open_close');
    }

    public function rules(): array
    {
        return [
            'closing_amount_cash' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'closing_amount_cash.required' => 'Le montant réel compté en espèces à la fermeture est requis.',
            'closing_amount_cash.min' => 'Le montant ne peut pas être négatif.',
        ];
    }
}
