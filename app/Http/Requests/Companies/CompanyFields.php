<?php

namespace App\Http\Requests\Companies;

use Illuminate\Validation\Rule;

/**
 * Champs communs à la création et à la modification d'une compagnie (étape A).
 */
final class CompanyFields
{
    /** Champs texte nettoyés avant validation (espaces retirés, vide enregistré comme absent). */
    public const TEXT = ['name', 'short_name', 'legal_form', 'rccm', 'dfe', 'address', 'phone', 'email', 'signatory_name', 'signatory_title'];

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(?int $ignoreId): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:160', Rule::unique('compagnies', 'name')->ignore($ignoreId)],
            // Fiche d'identité (02/12/2026).
            'short_name' => ['nullable', 'string', 'max:30'],
            'legal_form' => ['nullable', 'string', 'max:60'],
            'signatory_name' => ['nullable', 'string', 'max:120'],
            'signatory_title' => ['nullable', 'string', 'max:120'],
            'rccm' => ['nullable', 'string', 'max:60'],
            'dfe' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            // Quota de stockage en Go (décision B4) ; vide : illimité.
            'storage_quota_gb' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Saisissez le nom de la compagnie.',
            'name.min' => 'Le nom doit contenir au moins 2 caractères.',
            'name.max' => 'Le nom ne peut pas dépasser 160 caractères.',
            'name.unique' => 'Une compagnie porte déjà ce nom.',
            'email.email' => 'Cette adresse e-mail n\'est pas valide.',
            'short_name.max' => 'Le sigle ne peut pas dépasser 30 caractères.',
            'legal_form.max' => 'La forme juridique ne peut pas dépasser 60 caractères.',
            'signatory_name.max' => 'Le nom du signataire ne peut pas dépasser 120 caractères.',
            'signatory_title.max' => 'La fonction du signataire ne peut pas dépasser 120 caractères.',
            'storage_quota_gb.integer' => 'Le quota s\'exprime en gigaoctets entiers.',
            'storage_quota_gb.min' => 'Le quota doit être d\'au moins 1 Go (laissez vide pour illimité).',
            'storage_quota_gb.max' => 'Le quota ne peut pas dépasser 100 000 Go.',
        ];
    }
}
