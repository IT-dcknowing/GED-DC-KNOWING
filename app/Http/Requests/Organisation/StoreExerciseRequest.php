<?php

namespace App\Http\Requests\Organisation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création manuelle d'un exercice (lot 2.3, Q-10).
 *
 * Le client vient de l'URL. L'exercice suit l'année civile ; une année future n'est
 * jamais créée à la main : l'exercice N+1 s'ouvre automatiquement le 1er janvier.
 * Le doublon client et année est refusé par ExerciseService.
 */
class StoreExerciseRequest extends FormRequest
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
            'annee' => ['required', 'integer', 'min:2000', 'max:'.now()->year],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'annee.required' => 'Saisissez l\'année de l\'exercice.',
            'annee.integer' => 'Saisissez une année sur 4 chiffres (ex. 2025).',
            'annee.min' => 'L\'année doit être postérieure ou égale à 2000.',
            'annee.max' => 'Un exercice futur ne se crée pas à la main : il s\'ouvre automatiquement le 1er janvier.',
        ];
    }
}
