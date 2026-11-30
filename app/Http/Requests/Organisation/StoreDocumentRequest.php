<?php

namespace App\Http\Requests\Organisation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation de la requête de dépôt de document (lot 3.2).
 */
class StoreDocumentRequest extends FormRequest
{
    /**
     * Determine si l'utilisateur peut entrer dans cette boucle.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', App\Models\Document::class);
    }

    /**
     * Règles de validation.
     */
    public function rules(): array
    {
        return [
            'client_id' => ['nullable', 'exists:clients,id'],
            'folder_id' => ['required', 'exists:folders,id'],
            'document_type_id' => ['nullable', 'exists:document_types,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'name' => ['required', 'string', 'max:255'],
            'document_date' => ['nullable', 'date'],
            'comment' => ['nullable', 'string'],
            'file' => ['required', 'file', 'max:' . config('ged.document_max_size', '10MB')],
            'workflow_status' => ['sometimes', 'string', 'max:30'],
            'is_signed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     |--------------------------------------------------------------------------
     | Messages de validation personnalisés
     |--------------------------------------------------------------------------
     */
    public function messages(): array
    {
        return [
            'file.max' => 'Le fichier dépasse la taille maximale autorisée.',
            'file.file'   => 'Le fichier est requis.',
        ];
    }
}