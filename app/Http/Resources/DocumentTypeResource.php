<?php

namespace App\Http\Resources;

use App\Models\DocumentType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'requires_validation' => (bool) $this->requires_validation,
            'is_active' => $this->is_active !== false,
            'space' => $this->space,
            'target' => $this->target,
            'cabinet_only' => (bool) $this->cabinet_only,
            'file_extensions' => $this->file_extensions,
            'description' => $this->description,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'code' => $this->category->code,
                'name' => $this->category->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
