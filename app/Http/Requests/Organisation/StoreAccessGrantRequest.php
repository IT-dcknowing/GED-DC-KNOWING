<?php

namespace App\Http\Requests\Organisation;

use App\Models\AccessGrant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Attribution d'un accès nominatif (lot 2.4, décisions P1 à P5) : compte, périmètre (client,
 * département ou dossier d'un client), mode et date de fin facultative.
 */
class StoreAccessGrantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(AccessGrant::TYPES)],
            'target_id' => ['required', 'integer'],
            'mode' => ['required', Rule::in([AccessGrant::MODE_READ, AccessGrant::MODE_DEPOSIT])],
            'ends_on' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Sélectionnez un compte.',
            'type.required' => 'Choisissez le type de périmètre.',
            'type.in' => 'Le type de périmètre est invalide.',
            'target_id.required' => 'Choisissez le client, le département ou le dossier.',
            'mode.in' => 'Choisissez « Consultation » ou « Consultation et dépôt ».',
            'ends_on.after_or_equal' => 'La date de fin ne peut pas être passée.',
        ];
    }
}
