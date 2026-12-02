<?php

namespace App\Http\Resources;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compagnie telle que présentée au Super Administrateur (étape A).
 *
 * @mixin Company
 */
class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            // Fiche d'identité (02/12/2026).
            'short_name' => $this->short_name,
            'legal_form' => $this->legal_form,
            'signatory_name' => $this->signatory_name,
            'signatory_title' => $this->signatory_title,
            'rccm' => $this->rccm,
            'dfe' => $this->dfe,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'is_active' => (bool) $this->is_active,
            // Nature de l'organisation (02/12/2026).
            'type' => $this->organizationType()->value,
            'type_label' => $this->organizationType()->label(),
            // Quota de stockage (décision B4) : Go, vide pour illimité ; espace utilisé en octets (taille en clair).
            'storage_quota_gb' => $this->storage_quota_gb,
            'storage_used_bytes' => (int) ($this->storage_used_bytes ?? 0),
            'logo_url' => $this->logoUrl(),
            'stamp_url' => $this->stampUrl(),
            'users_count' => $this->whenCounted('users'),
            'administrators' => $this->whenLoaded('administrators', fn () => $this->administrators->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null),
        ];
    }
}
