<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Métadonnées d'un document (lot 3.3, CDC section 10).
 *
 * Stocke des paires clé-valeur personnalisées attachées à un document
 * ou à un type de document. Exemples : effet, signature requise,
 * date limite, numéro de pli, etc.
 */
#[Fillable(['document_id', 'document_type_id', 'key', 'value'])]
class DocumentMetadata extends Model
{
    protected $table = 'document_metadata';

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function auditReference(): array
    {
        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'key' => $this->key,
            'value' => $this->value,
        ];
    }
}