<?php

namespace App\Http\Resources;

use App\Models\AccessGrant;
use App\Services\Organisation\AccessGrantService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Accès nominatif (lot 2.4) : périmètre, mode, date de fin, auteur.
 *
 * @mixin AccessGrant
 */
class AccessGrantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $expired = $this->ends_on !== null && $this->ends_on->lt(now()->startOfDay());

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'type' => $this->grantable_type,
            'target_id' => $this->grantable_id,
            'target' => AccessGrantService::targetLabel($this->resource),
            'mode' => $this->mode,
            'mode_label' => AccessGrant::MODE_LABELS[$this->mode] ?? $this->mode,
            'ends_on' => $this->ends_on?->toDateString(),
            'expired' => $expired,
            'created_by' => $this->creator?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
