<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Type documentaire (lot 3.1, CDC section 9, Q-07).
 *
 * Exemples : DECL (déclarations), FACT (factures), BIL (bilans), …
 * Un type appartient à une catégorie et peut être soumis à validation.
 */
#[Fillable(['company_id', 'document_category_id', 'space', 'code', 'name', 'target', 'cabinet_only', 'position', 'requires_validation', 'is_active', 'file_extensions', 'description'])]
class DocumentType extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['requires_validation' => 'boolean', 'is_active' => 'boolean', 'cabinet_only' => 'boolean', 'position' => 'integer'];
    }

    /**
     * Dossier de rangement : la clé du modèle, avec l'exercice pour les rubriques d'un exercice.
     */
    public function targetsExercise(): bool
    {
        return str_starts_with((string) $this->target, 'ex/');
    }

    /**
     * @return BelongsTo<DocumentCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    /**
     * @return array{id: int, code: string, name: string, requires_validation: bool}
     */
    public function auditReference(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'requires_validation' => (bool) $this->requires_validation,
        ];
    }

    /**
     * Retourne la liste des extensions autorisées sous forme de tableau.
     *
     * @return array<string>
     */
    public function allowedExtensions(): array
    {
        if (! $this->file_extensions) {
            return [];
        }

        return array_map('trim', explode(',', $this->file_extensions));
    }
}
