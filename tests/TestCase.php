<?php

namespace Tests;

use App\Models\Company;
use App\Services\Organisation\DocumentReferentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Une installation neuve ne contient aucune organisation (02/12/2026). Les tests travaillent
        // dans une organisation de type cabinet nommée « DC-KNOWING » (code DCK), créée ici.
        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)
            && ! Company::query()->where('code', 'DCK')->exists()) {
            $company = Company::query()->create(['name' => 'DC-KNOWING', 'slug' => 'dc-knowing', 'code' => 'DCK', 'type' => 'cabinet', 'is_active' => true]);
            // Comme une organisation créée par le Super Administrateur : référentiel documentaire.
            app(DocumentReferentialService::class)->seedForCompany($company->id);
        }
    }
}
