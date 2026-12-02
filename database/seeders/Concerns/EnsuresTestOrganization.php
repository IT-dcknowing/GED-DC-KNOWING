<?php

namespace Database\Seeders\Concerns;

use App\Enums\OrganizationType;
use App\Models\Company;
use App\Models\DocumentType;
use App\Services\Organisation\DocumentReferentialService;
use App\Services\Organisation\FolderService;

/**
 * Organisation de test des seeders de développement et Postman (02/12/2026).
 *
 * DC-KNOWING n'est plus créée par les migrations sur une installation neuve : les seeders de test
 * la créent au besoin (cabinet, arborescence, référentiel). Jamais utilisé en production.
 */
trait EnsuresTestOrganization
{
    protected function ensureTestOrganization(string $code = 'DCK', string $name = 'DC-KNOWING', OrganizationType $type = OrganizationType::Cabinet): Company
    {
        $company = Company::query()->firstOrCreate(
            ['code' => $code],
            ['name' => $name, 'slug' => strtolower($code), 'is_active' => true, 'type' => $type->value],
        );

        app(FolderService::class)->ensureReferenceTree($company->id);

        if (! DocumentType::withoutGlobalScopes()->where('company_id', $company->id)->exists()) {
            app(DocumentReferentialService::class)->seedForCompany($company->id);
        }

        return $company;
    }
}
