<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class SettleDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('debts.settle');
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'string', 'in:cash,momo_mtn,momo_moov,momo_wave,momo_celtiis,card,bank_transfer,cheque'],
            'cash_session_id' => ['nullable', 'integer', 'exists:cash_sessions,id'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Le montant du remboursement est obligatoire.',
            'amount.min' => 'Le montant doit être au moins de 1 FCFA.',
            'payment_method.required' => 'Le mode de paiement est requis.',
        ];
    }
}
