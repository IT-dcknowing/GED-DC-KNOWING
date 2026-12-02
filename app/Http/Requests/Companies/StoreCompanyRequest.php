<?php

namespace App\Http\Requests\Companies;

use App\Enums\OrganizationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création d'une compagnie (étape A). Le code est court, en majuscules, unique et définitif (décision d).
 */
class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'name', 'rccm', 'dfe', 'address', 'phone', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $field === 'code' ? mb_strtoupper($value) : ($value === '' ? null : $value)]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9]{2,10}$/', Rule::unique('compagnies', 'code')],
            // Nature de l'organisation (02/12/2026) : obligatoire, non modifiable ensuite.
            'type' => ['required', Rule::enum(OrganizationType::class)],
            ...CompanyFields::rules(null),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Saisissez le code de la compagnie.',
            'code.regex' => 'Le code contient 2 à 10 lettres majuscules ou chiffres (ex. ACME).',
            'code.unique' => 'Une compagnie utilise déjà ce code.',
            'type.required' => 'Précisez la nature de l\'organisation : cabinet ou entreprise.',
            'type.enum' => 'La nature de l\'organisation est « cabinet » ou « entreprise ».',
            ...CompanyFields::messages(),
        ];
    }
}
