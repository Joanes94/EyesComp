<?php

namespace App\Http\Requests\Organization;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('users.update');
    }

    public function rules(): array
    {
        /** @var User|null $targetUser */
        $targetUser = $this->route('user');
        $userId = $targetUser?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($userId)],
            'password' => ['nullable', 'string', 'min:6'],
            'pin_code' => ['nullable', 'string', 'digits_between:4,6'],
            'role' => ['nullable', 'string', 'in:owner,manager,cashier,stock_keeper'],
            'roles' => ['nullable', 'array', 'min:1'],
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
            'name.required' => 'Le nom complet est obligatoire.',
            'email.unique' => 'Cette adresse e-mail est déjà utilisée.',
            'phone.unique' => 'Ce numéro de téléphone est déjà utilisé.',
            'password.min' => 'Le mot de passe doit contenir au moins 6 caractères.',
            'pin_code.digits_between' => 'Le code PIN doit contenir entre 4 et 6 chiffres.',
        ];
    }
}
