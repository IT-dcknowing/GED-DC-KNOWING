<?php

namespace App\Http\Requests\Companies;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Modification d'une compagnie (étape A). Le code n'est pas modifiable.
 */
class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'rccm', 'dfe', 'address', 'phone', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $value === '' ? null : $value]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Company $company */
        $company = $this->route('company');

        return [
            'code' => ['prohibited'],
            'type' => ['prohibited'],
            ...array_map(fn (array $rules) => ['sometimes', ...$rules], CompanyFields::rules($company->id)),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.prohibited' => 'Le code d\'une compagnie ne peut pas être modifié.',
            'type.prohibited' => 'La nature d\'une organisation (cabinet ou entreprise) ne peut pas être modifiée après sa création.',
            ...CompanyFields::messages(),
        ];
    }
}
