<?php

namespace App\Http\Requests\Companies;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fiche d'identité modifiée par l'Administrateur de sa compagnie (02/12/2026). Le code, le type
 * et le quota de stockage restent réservés au Super Administrateur.
 */
class UpdateCompanyIdentityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (CompanyFields::TEXT as $field) {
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
        $fields = array_intersect_key(
            CompanyFields::rules((int) $this->user()?->company_id),
            array_flip(CompanyFields::TEXT),
        );

        return [
            'code' => ['prohibited'],
            'type' => ['prohibited'],
            'storage_quota_gb' => ['prohibited'],
            ...array_map(fn (array $rules) => ['sometimes', ...$rules], $fields),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...CompanyFields::messages(),
            'code.prohibited' => 'Le code de l\'organisation ne se modifie pas.',
            'type.prohibited' => 'Le type de l\'organisation ne se modifie pas.',
            'storage_quota_gb.prohibited' => 'Le quota de stockage est fixé par le Super Administrateur.',
        ];
    }
}
