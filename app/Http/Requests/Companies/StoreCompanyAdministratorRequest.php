<?php

namespace App\Http\Requests\Companies;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création d'un Administrateur de compagnie par le Super Administrateur (étape A, M1).
 */
class StoreCompanyAdministratorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Saisissez le nom de l\'administrateur.',
            'email.required' => 'Saisissez l\'adresse e-mail de l\'administrateur.',
            'email.email' => 'Cette adresse e-mail n\'est pas valide.',
            'email.unique' => 'Un compte existe déjà avec cette adresse e-mail.',
        ];
    }
}
