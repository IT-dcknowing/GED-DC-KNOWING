<?php

namespace Tests\Feature\Documents;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Folder;
use App\Models\User;
use App\Services\Organisation\ExerciseService;
use App\Services\Organisation\FolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * INC-07 et verrouillage (décisions L1 à L3) : métadonnées modifiables avec nom recalculé et
 * journal ; document validé modifiable par son valideur ou le Responsable GED ; déplacement et
 * corbeille d'un document validé réservés au Responsable GED et à l'Administrateur, avec motif.
 */
class DocumentMetadataTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private Department $compta;

    private Client $client;

    private User $collaborator;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        Storage::fake('local');

        $this->compta = Department::create(['code' => 'DEP-01', 'name' => 'Comptabilité', 'is_active' => true]);
        app(FolderService::class)->ensureCabinetTree();
        $this->client = Client::create(['code' => 'CLI-0042', 'name' => 'KANGA DISTRIBUTION', 'is_active' => true]);
        $this->client->departments()->attach($this->compta->id);
        app(FolderService::class)->createForClient($this->client);
        app(ExerciseService::class)->open($this->client, 2026, null);
        $this->collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);
        $this->manager = $this->makeUser(RoleName::DepartmentManager, ['department_id' => $this->compta->id]);
    }

    private function deposit(string $type = 'FACT-ACH', string $body = 'facture'): int
    {
        return $this->actingAs($this->collaborator)->post('/api/v1/documents', [
            'space' => 'client',
            'client_id' => $this->client->id,
            'document_type_id' => DocumentType::query()->where('code', $type)->value('id'),
            'exercise' => 2026,
            'document_date' => '2026-03-15',
            'tiers' => 'Orange CI',
            'label' => 'Abonnement fibre mars',
            'amount' => 45000,
            'files' => [UploadedFile::fake()->createWithContent('f.pdf', "%PDF-1.4\n% {$body}\n%%EOF\n")],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.0.id');
    }

    public function test_metadata_are_updated_the_name_is_recomputed_and_journaled(): void
    {
        $id = $this->deposit();
        $before = Document::query()->find($id);

        $this->actingAs($this->collaborator)->patchJson("/api/v1/documents/{$id}", ['tiers' => 'MTN CI', 'amount' => 52000, 'document_date' => '2026-03-20'])
            ->assertOk()
            ->assertJsonPath('data.name', '2026-03-20_CLI-0042_FACT-ACH_MTN-CI_Abonnement-fibre-mars.pdf')
            ->assertJsonPath('data.tiers', 'MTN CI')
            ->assertJsonPath('data.amount', 52000)
            ->assertJsonPath('data.versions_count', 1);

        $log = AuditLog::query()->where('event', AuditEvent::DocumentMetadataUpdated->value)->sole();
        $this->assertSame('Orange CI', $log->details['before']['tiers']);
        $this->assertSame($before->stored_name, $log->details['before']['name']);
        $this->assertSame('2026-03-20_CLI-0042_FACT-ACH_MTN-CI_Abonnement-fibre-mars.pdf', $log->details['after']['name']);

        $this->actingAs($this->collaborator)->patchJson("/api/v1/documents/{$id}", ['label' => ''])->assertUnprocessable()->assertJsonValidationErrors(['label']);
        $this->actingAs($this->makeUser(RoleName::Intern))->patchJson("/api/v1/documents/{$id}", ['tiers' => 'X'])->assertForbidden();
    }

    public function test_a_validated_document_is_edited_by_its_validator_or_the_ged_manager_only(): void
    {
        $id = $this->deposit('DECL-TVA', 'tva');
        $this->actingAs($this->manager)->postJson("/api/v1/documents/{$id}/approve")->assertOk();

        $this->actingAs($this->collaborator)->getJson("/api/v1/documents/{$id}")->assertJsonPath('data.can.edit', false);
        $this->actingAs($this->collaborator)->patchJson("/api/v1/documents/{$id}", ['tiers' => 'DGI'])->assertForbidden();
        $this->actingAs($this->manager)->patchJson("/api/v1/documents/{$id}", ['tiers' => 'DGI'])->assertOk()->assertJsonPath('data.status', 'valide');
        $this->actingAs($this->makeUser(RoleName::GedManager))->patchJson("/api/v1/documents/{$id}", ['label' => 'TVA mars'])->assertOk();
    }

    public function test_a_validated_document_moves_or_goes_to_the_trash_only_with_the_ged_manager_and_a_reason(): void
    {
        $id = $this->deposit('DECL-TVA', 'tva');
        $this->actingAs($this->manager)->postJson("/api/v1/documents/{$id}/approve")->assertOk();
        $other = Folder::query()->where('client_id', $this->client->id)->where('model_key', 'ex/fx/aco')->value('id');
        $ged = $this->makeUser(RoleName::GedManager);

        // Le responsable de département avait documents.delete : plus sur un document validé.
        $this->actingAs($this->manager)->deleteJson("/api/v1/documents/{$id}", ['reason' => 'Erreur de classement'])->assertForbidden();
        $this->actingAs($this->collaborator)->postJson("/api/v1/documents/{$id}/move", ['destination_id' => $other])->assertForbidden();

        $this->actingAs($ged)->postJson("/api/v1/documents/{$id}/move", ['destination_id' => $other])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason' => 'obligatoire']);
        $this->actingAs($ged)->postJson("/api/v1/documents/{$id}/move", ['destination_id' => $other, 'reason' => 'Mauvaise rubrique fiscale'])->assertOk();
        $this->assertSame('Mauvaise rubrique fiscale', AuditLog::query()->where('event', AuditEvent::DocumentMoved->value)->latest('id')->first()->details['reason']);

        $this->actingAs($ged)->deleteJson("/api/v1/documents/{$id}", ['reason' => 'court'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->actingAs($this->makeUser(RoleName::CompanyAdmin))->deleteJson("/api/v1/documents/{$id}", ['reason' => 'Doublon validé par erreur'])->assertOk();
    }

    public function test_a_closed_exercise_blocks_metadata_changes(): void
    {
        $id = $this->deposit();
        Folder::query()->where('client_id', $this->client->id)->update(['is_read_only' => true]);

        $this->actingAs($this->collaborator)->getJson("/api/v1/documents/{$id}")->assertJsonPath('data.can.edit', false);
        $this->actingAs($this->collaborator)->patchJson("/api/v1/documents/{$id}", ['tiers' => 'MTN CI'])
            ->assertUnprocessable()->assertJsonValidationErrors(['document' => 'clôturé']);
    }
}
