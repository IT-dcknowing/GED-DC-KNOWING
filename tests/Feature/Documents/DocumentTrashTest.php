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
use App\Services\Organisation\ExerciseService;
use App\Services\Organisation\FolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Lot 3.6 : suppression logique, corbeille et restauration (MAN-04), sans suppression définitive (X6).
 */
class DocumentTrashTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private Department $compta;

    private Client $client;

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
    }

    private function folder(string $key): Folder
    {
        return Folder::query()->where('client_id', $this->client->id)->where('model_key', $key)->firstOrFail();
    }

    private function deposit($user, ?int $folderId = null, string $body = 'facture'): int
    {
        return $this->actingAs($user)->post('/api/v1/documents', [
            'space' => 'client',
            'client_id' => $this->client->id,
            'document_type_id' => DocumentType::query()->where('code', 'REL-BQ')->value('id'),
            'exercise' => 2026,
            'folder_id' => $folderId,
            'document_date' => '2026-03-31',
            'tiers' => 'SGBCI',
            'label' => 'Relevé mars',
            'files' => [UploadedFile::fake()->createWithContent('releve.pdf', "%PDF-1.4\n% {$body}\n%%EOF\n")],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.0.id');
    }

    private function trashList($user): array
    {
        return $this->actingAs($user)->getJson("/api/v1/explorer/trash?space=client&client_id={$this->client->id}")->assertOk()->json('data');
    }

    public function test_a_deleted_document_goes_to_the_trash_and_keeps_its_file(): void
    {
        $manager = $this->makeUser(RoleName::GedManager);
        $id = $this->deposit($manager);
        $path = Document::query()->find($id)->currentVersion->storage_path;

        $this->actingAs($manager)->deleteJson("/api/v1/documents/{$id}", ['reason' => 'Doublon détecté lors de la revue'])->assertOk();

        $this->actingAs($manager)->getJson('/api/v1/explorer/documents?folder_id='.$this->folder('ex/pc/bq')->id)->assertJsonCount(0, 'data');
        $trash = $this->trashList($manager);
        $this->assertCount(1, $trash);
        $this->assertSame($manager->name, $trash[0]['deleted_by']);
        $this->assertTrue($trash[0]['can']['restore']);
        $this->assertFalse($trash[0]['can']['download']);

        Storage::disk('local')->assertExists($path);
        $this->actingAs($manager)->get("/api/v1/documents/{$id}/download")->assertNotFound();
        $log = AuditLog::query()->where('event', AuditEvent::DocumentDeleted->value)->sole();
        $this->assertSame('Doublon détecté lors de la revue', $log->details['reason']);
    }

    public function test_a_document_is_restored_in_its_folder_with_a_suffix_if_the_name_is_taken(): void
    {
        $manager = $this->makeUser(RoleName::GedManager);
        $id = $this->deposit($manager);
        $this->actingAs($manager)->deleteJson("/api/v1/documents/{$id}")->assertOk();

        // Même nom déposé entre-temps (autre contenu).
        $this->deposit($manager, null, 'nouvelle version');

        $this->actingAs($manager)->postJson("/api/v1/documents/{$id}/restore")->assertOk()
            ->assertJsonPath('data.folder_id', $this->folder('ex/pc/bq')->id)
            ->assertJsonPath('data.name', '2026-03-31_CLI-0042_REL-BQ_SGBCI_Releve-mars-2.pdf');

        $this->assertCount(0, $this->trashList($manager));
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::DocumentRestored->value)->count());
        $this->actingAs($manager)->postJson("/api/v1/documents/{$id}/restore")->assertNotFound();
    }

    public function test_deletion_and_restoration_require_the_permission(): void
    {
        $manager = $this->makeUser(RoleName::GedManager);
        $id = $this->deposit($manager);
        $collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);

        $this->actingAs($collaborator)->deleteJson("/api/v1/documents/{$id}")->assertForbidden();
        $this->actingAs($this->makeUser(RoleName::Auditor))->deleteJson("/api/v1/documents/{$id}")->assertForbidden();

        $this->actingAs($manager)->deleteJson("/api/v1/documents/{$id}")->assertOk();
        $this->actingAs($collaborator)->postJson("/api/v1/documents/{$id}/restore")->assertForbidden();
        $this->assertFalse($this->trashList($collaborator)[0]['can']['restore']);
    }

    public function test_a_closed_exercise_protects_its_documents(): void
    {
        $manager = $this->makeUser(RoleName::GedManager);
        $id = $this->deposit($manager);
        Folder::query()->where('client_id', $this->client->id)->withinPath($this->folder('ex')->path)->update(['is_read_only' => true]);

        $this->actingAs($manager)->deleteJson("/api/v1/documents/{$id}")
            ->assertUnprocessable()->assertJsonValidationErrors(['document' => 'exercice clôturé']);
    }

    public function test_a_folder_holding_trashed_documents_is_not_deleted(): void
    {
        $manager = $this->makeUser(RoleName::GedManager);
        $sgbci = app(FolderService::class)->create($this->folder('ex/pc/bq'), 'Compte SGBCI', $manager);
        $id = $this->deposit($manager, $sgbci->id);
        $this->actingAs($manager)->deleteJson("/api/v1/documents/{$id}")->assertOk();

        $this->actingAs($manager)->deleteJson("/api/v1/folders/{$sgbci->id}")
            ->assertUnprocessable()->assertJsonValidationErrors(['folder' => 'corbeille']);

        $this->actingAs($manager)->postJson("/api/v1/documents/{$id}/restore")->assertOk();
        $this->actingAs($manager)->postJson("/api/v1/documents/{$id}/move", ['destination_id' => $this->folder('ex/pc/bq')->id])->assertOk();
        $this->actingAs($manager)->deleteJson("/api/v1/folders/{$sgbci->id}")->assertOk();
    }
}
