<?php

namespace Tests\Feature\Folders;

use App\Enums\AuditEvent;
use App\Enums\FolderKind;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Folder;
use App\Services\Organisation\FolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Nouvelle rubrique de premier niveau dans l'Espace Cabinet (décisions D1 à D3 du 01/12/2026) :
 * droit « Créer des dossiers », visible par toute la compagnie, utilisable comme les autres.
 */
class CabinetRubricTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        Storage::fake('local');
        app(FolderService::class)->ensureCabinetTree();
    }

    private function roots(): array
    {
        return Folder::query()->where('space', 'cabinet')->whereNull('parent_id')->orderBy('position')->pluck('name')->all();
    }

    public function test_a_ged_manager_creates_a_cabinet_rubric_visible_to_the_whole_company(): void
    {
        $ged = $this->makeUser(RoleName::GedManager);
        $before = Folder::query()->where('space', 'cabinet')->whereNull('parent_id')->count();

        $this->actingAs($ged)->getJson('/api/v1/explorer/tree?space=cabinet')->assertOk()->assertJsonPath('meta.can_add_rubric', true);

        $id = $this->actingAs($ged)->postJson('/api/v1/folders', ['space' => 'cabinet', 'name' => '  Juridique   cabinet '])
            ->assertCreated()
            ->assertJsonPath('message', 'Rubrique créée.')
            ->json('data.id');

        $folder = Folder::query()->findOrFail($id);
        $this->assertSame('Juridique cabinet', $folder->name);
        $this->assertNull($folder->parent_id);
        $this->assertSame('cabinet', $folder->space);
        $this->assertSame(1, $folder->level);
        $this->assertSame(FolderKind::Free, $folder->kind);
        $this->assertNull($folder->permission);
        $this->assertSame('CABINET/Juridique cabinet', $folder->path);
        $this->assertSame(str_pad((string) ($before + 1), 2, '0', STR_PAD_LEFT), $folder->code);
        $this->assertSame('Juridique cabinet', last($this->roots()));
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::FolderCreated)->count());

        // Visible par un collaborateur de la compagnie, qui peut y déposer.
        $collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => Department::create(['code' => 'DEP-01', 'name' => 'Comptabilité', 'is_active' => true])->id]);
        $tree = $this->actingAs($collaborator)->getJson('/api/v1/explorer/tree?space=cabinet')->assertOk();
        $this->assertContains('Juridique cabinet', collect($tree->json('data'))->pluck('name')->all());
        $node = collect($tree->json('data'))->firstWhere('id', $id);
        $this->assertTrue($node['accepts_documents']);
        $this->assertTrue($node['custom']);
        $this->assertFalse($tree->json('meta.can_add_rubric'));

        $this->actingAs($collaborator)->post('/api/v1/documents', [
            'space' => 'cabinet',
            'document_type_id' => DocumentType::query()->where('space', 'cabinet')->value('id'),
            'folder_id' => $id,
            'document_date' => '2026-03-15',
            'label' => 'Statuts du cabinet',
            'files' => [UploadedFile::fake()->createWithContent('s.pdf', "%PDF-1.4\n% statuts\n%%EOF\n")],
        ], ['Accept' => 'application/json'])->assertCreated();

        // Sous-dossier possible, et renommage.
        $this->actingAs($ged)->postJson('/api/v1/folders', ['parent_id' => $id, 'name' => 'Contrats'])->assertCreated();
        $this->actingAs($ged)->patchJson("/api/v1/folders/{$id}", ['name' => 'Juridique'])->assertOk();
        $this->assertSame('CABINET/Juridique', $folder->fresh()->path);
    }

    public function test_names_are_unique_and_rights_are_checked(): void
    {
        $ged = $this->makeUser(RoleName::GedManager);

        $this->actingAs($ged)->postJson('/api/v1/folders', ['space' => 'cabinet', 'name' => 'finance CABINET'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name' => 'porte déjà ce nom']);
        $this->actingAs($ged)->postJson('/api/v1/folders', ['name' => 'Sans espace'])
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);

        // Sans le droit « Créer des dossiers » : refusé.
        $auditor = $this->makeUser(RoleName::Auditor);
        $this->actingAs($auditor)->postJson('/api/v1/folders', ['space' => 'cabinet', 'name' => 'Essai'])->assertForbidden();

        // Compte de la plateforme : aucun accès au contenu.
        $platform = $this->makeUser(RoleName::SuperAdmin);
        $this->actingAs($platform)->postJson('/api/v1/folders', ['space' => 'cabinet', 'name' => 'Essai'])->assertForbidden();

        $this->assertNotContains('Essai', $this->roots());
    }
}
