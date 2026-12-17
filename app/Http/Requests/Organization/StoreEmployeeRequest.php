<?php

namespace App\Http\Requests\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('users.create');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:30', Rule::unique('users', 'phone')],
            'password' => ['required', 'string', 'min:6'],
            'pin_code' => ['nullable', 'string', 'digits_between:4,6'],
            'role' => ['required_without:roles', 'nullable', 'string', 'in:manager,cashier,stock_keeper'],
            'roles' => ['required_without:role', 'nullable', 'array', 'min:1'],
            'roles.*' => ['string', 'in:manager,cashier,stock_keeper'],
            'status' => ['nullable', 'string', 'in:active,inactive'],
            'store_ids' => ['nullable', 'array'],
            'store_ids.*' => ['integer', 'exists:stores,id'],
            'default_store_id' => ['nullable', 'integer', 'exists:stores,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom complet de l’employé est obligatoire.',
            'email.required_without' => 'Veuillez renseigner un email ou un numéro de téléphone.',
            'phone.required_without' => 'Veuillez renseigner un téléphone ou un email.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée par un autre compte.',
            'phone.unique' => 'Ce numéro de téléphone est déjà utilisé par un autre compte.',
            'password.required' => 'Le mot de passe initial est obligatoire.',
            'password.min' => 'Le mot de passe doit contenir au moins 6 caractères.',
            'pin_code.digits_between' => 'Le code PIN doit contenir entre 4 et 6 chiffres.',
            'role.in' => 'Le rôle doit être Gérant, Caissier ou Magasinier.',
        ];
    }
}
