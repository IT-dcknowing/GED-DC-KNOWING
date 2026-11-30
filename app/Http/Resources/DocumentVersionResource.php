<?php

namespace App\Http\Resources;

use App\Models\DocumentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne de l'historique des versions d'un document (lot 3.3).
 *
 * @mixin DocumentVersion
 */
class DocumentVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->version_number,
            'name' => $this->stored_name,
            'original_name' => $this->original_name,
            'extension' => $this->extension,
            'size_bytes' => $this->size_bytes,
            'note' => $this->note,
            'uploader' => $this->uploader?->name,
            'created_at' => $this->created_at?->toIso8601String(),
            'current' => $this->id === $this->document?->current_version_id,
        ];
    }
}
