<?php

namespace App\Http\Resources;

use App\Models\Exercise;
use App\Services\Organisation\ArchiveService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * Exercice annuel tel que présenté par le module Exercices (lot 2.3, maquette vExercises).
 *
 * @mixin Exercise
 */
class ExerciseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'client_id' => $this->client_id,
            'client' => $this->whenLoaded('client', fn () => [
                'id' => $this->client->id,
                'code' => $this->client->code,
                'name' => $this->client->name,
            ]),
            'annee' => $this->annee,
            'statut' => $this->statut,
            'statut_label' => $this->statutLabel(),
            'opened_on' => $this->created_at?->toDateString(),
            'date_cloture' => $this->date_cloture?->toDateString(),
            'cloture_par' => $this->whenLoaded('cloturePar', fn () => $this->cloturePar ? [
                'id' => $this->cloturePar->id,
                'name' => $this->cloturePar->name,
            ] : null),
            'reopened_at' => $this->reopened_at?->toIso8601String(),
            'reopened_by' => $this->whenLoaded('reopenedBy', fn () => $this->reopenedBy ? [
                'id' => $this->reopenedBy->id,
                'name' => $this->reopenedBy->name,
            ] : null),
            'reopen_reason' => $this->reopen_reason,
            'folder' => $this->whenLoaded('folder', fn () => $this->folder ? [
                'id' => $this->folder->id,
                'path' => $this->folder->path,
                'is_read_only' => $this->folder->is_read_only,
            ] : null),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            // Documents de l'exercice (hors corbeille) et état de l'archivage (module Archives).
            'documents_count' => ArchiveService::documents($this->resource)->count(),
            'archive' => $this->isArchive()
                ? ['state' => 'archive', 'at' => $this->archived_at?->toIso8601String(), 'by' => $this->archiver?->name]
                : ($this->hasArchiveProposal()
                    ? ['state' => 'propose', 'at' => $this->archive_proposed_at?->toIso8601String(), 'by' => $this->archiveProposer?->name]
                    : null),
            // Actions autorisées pour le compte connecté (le serveur les contrôle de nouveau à l'appel).
            'can' => $user ? [
                'close' => $this->isActif() && $this->annee < (int) now()->year && Gate::forUser($user)->allows('close', $this->resource),
                'reopen' => $this->isCloture() && Gate::forUser($user)->allows('reopen', $this->resource),
            ] : null,
        ];
    }
}
