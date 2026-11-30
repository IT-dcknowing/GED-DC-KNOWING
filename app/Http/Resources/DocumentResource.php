<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Services\Organisation\DocumentStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche d'un document pour l'Explorateur (lot 3.2).
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $version = $this->currentVersion;
        $user = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->stored_name,
            'label' => $this->label,
            'tiers' => $this->tiers,
            'amount' => $this->amount,
            'document_date' => $this->document_date?->toDateString(),
            'status' => $this->status,
            'space' => $this->space,
            'folder_id' => $this->folder_id,
            'client' => $this->client ? ['id' => $this->client->id, 'code' => $this->client->code, 'name' => $this->client->name] : null,
            'type' => $this->type ? ['id' => $this->type->id, 'code' => $this->type->code, 'name' => $this->type->name] : null,
            'depositor' => $this->depositor?->name,
            'deposited_at' => $this->created_at?->toIso8601String(),
            'versions_count' => $this->versions_count,
            'file' => $version ? [
                'extension' => $version->extension,
                'mime_type' => $version->mime_type,
                'size_bytes' => $version->size_bytes,
                'original_name' => $version->original_name,
                'scan_status' => $version->scan_status,
                'previewable' => DocumentStorageService::previewable($version->mime_type),
            ] : null,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'deleted_by' => $this->deleted_at ? \App\Models\User::query()->find($this->deleted_by)?->name : null,
            'can' => [
                'download' => $user ? $user->can('download', $this->resource) && ! $this->deleted_at : false,
                'move' => $user ? $user->can('move', $this->resource) && ! $this->deleted_at : false,
                'add_version' => $user ? $user->can('addVersion', $this->resource) && ! $this->deleted_at : false,
                'delete' => $user ? $user->can('delete', $this->resource) && ! $this->deleted_at : false,
                'restore' => $user ? $user->can('restore', $this->resource) && (bool) $this->deleted_at : false,
            ],
        ];
    }
}
