<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fichier d'une version de document (lot 3.2). Une version n'est jamais modifiée.
 */
#[Fillable([
    'document_id', 'version_number', 'stored_name', 'original_name', 'mime_type', 'extension',
    'size_bytes', 'sha256', 'storage_path', 'scan_status', 'note', 'uploader_id', 'created_at',
])]
class DocumentVersion extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['version_number' => 'integer', 'size_bytes' => 'integer', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }
}
