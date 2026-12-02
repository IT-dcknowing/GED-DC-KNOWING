<?php

namespace Tests\Feature\Organisation;

use App\Enums\RoleName;
use App\Models\Company;
use App\Models\DocumentCategory;
use App\Support\CodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Codes générés automatiquement à partir du nom (02/12/2026) : compagnies, départements, types
 * documentaires et groupes ; trois premières lettres et un numéro (TRA-01, ABS-01).
 */
class GeneratedCodesTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
    }

    public function test_the_prefix_follows_the_first_letters_of_the_name(): void
    {
        $this->assertSame('TRA', CodeGenerator::prefix('Transformation digitale'));
        $this->assertSame('ABS', CodeGenerator::prefix('ABS Corporation'));
        $this->assertSame('ECO', CodeGenerator::prefix('  économie générale'));
        $this->assertSame('LAP', CodeGenerator::prefix('La Poste'));
        $this->assertSame('RHX', CodeGenerator::prefix('RH'));
        $this->assertSame('TRA-03', CodeGenerator::next('Transport', fn (string $c) => in_array($c, ['TRA-01', 'TRA-02'], true)));
    }

    public function test_a_company_receives_its_code_from_its_name(): void
    {
        $platform = $this->makeUser(RoleName::SuperAdmin);

        $this->actingAs($platform)->postJson('/api/v1/companies', ['name' => 'ABS Corporation', 'type' => 'entreprise'])
            ->assertCreated()->assertJsonPath('data.code', 'ABS-01');
        $this->actingAs($platform)->postJson('/api/v1/companies', ['name' => 'Absolu Conseil', 'type' => 'cabinet'])
            ->assertCreated()->assertJsonPath('data.code', 'ABS-02');

        $this->assertSame('abs-01', Company::query()->where('code', 'ABS-01')->value('slug'));
    }

    public function test_a_department_receives_its_code_from_its_name(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);

        $this->actingAs($admin)->postJson('/api/v1/departments', ['name' => 'Transformation digitale'])
            ->assertCreated()->assertJsonPath('data.code', 'TRA-01');
        $this->actingAs($admin)->postJson('/api/v1/departments', ['name' => 'Trésorerie'])
            ->assertCreated()->assertJsonPath('data.code', 'TRE-01');
        $this->actingAs($admin)->postJson('/api/v1/departments', ['name' => 'Transport'])
            ->assertCreated()->assertJsonPath('data.code', 'TRA-02');
    }

    public function test_a_document_type_and_a_group_receive_their_code(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $category = DocumentCategory::query()->firstOrFail();

        $this->actingAs($admin)->postJson('/api/v1/document-types', [
            'document_category_id' => $category->id, 'name' => 'Note de frais', 'target' => 'ex/pc/aut',
        ])->assertCreated()->assertJsonPath('data.code', 'NOT-01');

        $this->actingAs($this->makeUser(RoleName::SuperAdmin))->postJson('/api/v1/admin/roles', [
            'label' => 'Assistant comptable', 'scope' => 'departement',
        ])->assertCreated()->assertJsonPath('data.key', 'ASS-01');
    }
}
