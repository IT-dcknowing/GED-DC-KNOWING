<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catégorie documentaire (lot 3.1, CDC section 9, Q-07).
 *
 * Exemples : Pièces comptables, États financiers, Déclarations fiscales,
 * Documents juridiques, Documents sociaux, Correspondance.
 */
#[Fillable(['company_id', 'code', 'name', 'description'])]
class DocumentCategory extends Model
{
    use BelongsToCompany;

    /**
     * @return HasMany<DocumentType, $this>
     */
    public function types(): HasMany
    {
        return $this->hasMany(DocumentType::class)->orderBy('code');
    }

    /**
     * @return array{id: int, code: string, name: string}
     */
    public function auditReference(): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'name' => $this->name];
    }
}
