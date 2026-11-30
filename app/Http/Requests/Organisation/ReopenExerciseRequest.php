<?php

namespace App\Http\Requests\Organisation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Réouverture d'un exercice clôturé (lot 2.3) : le motif est obligatoire et journalisé.
 */
class ReopenExerciseRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Indiquez le motif de la réouverture.',
            'reason.min' => 'Le motif doit contenir au moins 10 caractères.',
            'reason.max' => 'Le motif ne doit pas dépasser 500 caractères.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }
}
