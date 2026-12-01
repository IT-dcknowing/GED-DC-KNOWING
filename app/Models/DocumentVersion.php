<?php

namespace App\Models;

use App\Services\Documents\Crypto\DocumentCipher;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fichier d'une version de document (lot 3.2). Une version n'est jamais modifiée.
 *
 * Chiffrement (01/12/2026) : « encryption » vaut gedenc1-aes256gcm pour un fichier chiffré
 * (clé du fichier emballée dans wrapped_key avec la clé maîtresse key_id), « none » pour un
 * fichier antérieur pas encore migré (commande ged:documents-encrypt).
 */
#[Fillable([
    'document_id', 'company_id', 'version_number', 'stored_name', 'original_name', 'mime_type', 'extension',
    'size_bytes', 'sha256', 'content_hmac', 'storage_path', 'encryption', 'key_id', 'wrapped_key',
    'scan_status', 'note', 'uploader_id', 'created_at',
    'text_status', 'extracted_text', 'suggested_fields', 'preview_status', 'preview_storage_path',
    'preview_key_id', 'preview_wrapped_key', 'preview_size_bytes', 'processed_at',
])]
class DocumentVersion extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer', 'size_bytes' => 'integer', 'company_id' => 'integer', 'created_at' => 'datetime',
            'suggested_fields' => 'array', 'preview_size_bytes' => 'integer', 'processed_at' => 'datetime',
        ];
    }

    /**
     * La clé emballée n'apparaît jamais dans une sérialisation (journal, réponse JSON).
     *
     * @var list<string>
     */
    protected $hidden = ['wrapped_key', 'storage_path', 'extracted_text', 'preview_storage_path', 'preview_wrapped_key'];

    public function isEncrypted(): bool
    {
        return $this->encryption === DocumentCipher::FORMAT;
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
