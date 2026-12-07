<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class ImportCustomersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('customers.create');
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
            'on_duplicate' => ['nullable', 'string', 'in:skip,update'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Veuillez sélectionner un fichier Excel (.xlsx) ou CSV à importer.',
            'file.mimes' => 'Le fichier doit être au format Excel (.xlsx) ou CSV (.csv).',
            'file.max' => 'La taille maximale autorisée est de 5 Mo.',
        ];
    }
}
