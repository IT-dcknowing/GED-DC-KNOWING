<?php

namespace App\Http\Resources;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche d'identité de « mon organisation » (02/12/2026), vue par son Administrateur.
 *
 * @mixin Company
 */
class CompanyIdentityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'type' => $this->organizationType()->value,
            'type_label' => $this->organizationType()->label(),
            'name' => $this->name,
            'short_name' => $this->short_name,
            'legal_form' => $this->legal_form,
            'rccm' => $this->rccm,
            'dfe' => $this->dfe,
            'address' => $this->address,
            'phone' => $this->phone,
            'email' => $this->email,
            'signatory_name' => $this->signatory_name,
            'signatory_title' => $this->signatory_title,
            'logo_url' => $this->ownLogoUrl(),
            'stamp_url' => $this->ownStampUrl(),
        ];
    }
}
