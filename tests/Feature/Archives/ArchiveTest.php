<?php

namespace Tests\Feature\Archives;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Exercise;
use App\Models\Folder;
use App\Models\User;
use App\Services\Organisation\ExerciseService;
use App\Services\Organisation\FolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Archives (maquette : vArchives, RG-11, RG-12, décisions A1 à A4) : proposition, double
 * contrôle, documents non finalisés, retrait et refus motivés, lecture seule, réouverture.
 */
class ArchiveTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private Client $client;

    private Exercise $exercise;

    private User $ged;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        Storage::fake('local');

        $compta = Department::create(['code' => 'DEP-01', 'name' => 'Comptabilité', 'is_active' => true]);
        app(FolderService::class)->ensureCabinetTree();
        $this->client = Client::create(['code' => 'CLI-0042', 'name' => 'KANGA DISTRIBUTION', 'is_active' => true]);
        $this->client->departments()->attach($compta->id);
        app(FolderService::class)->createForClient($this->client);
        $this->exercise = app(ExerciseService::class)->open($this->client, 2025, null);

        $this->ged = $this->makeUser(RoleName::GedManager, ['name' => 'Awa Traoré']);
        $this->director = $this->makeUser(RoleName::Director, ['name' => 'Jean Kouassi']);
    }

    private function close(): void
    {
        app(ExerciseService::class)->close($this->exercise, $this->director);
    }

    private function act(User $user, string $action, array $body = []): TestResponse
    {
        return $this->actingAs($user)->postJson("/api/v1/exercises/{$this->exercise->id}/archive/{$action}", $body);
    }

    private function depositIn2025(User $user, string $type, string $body): int
    {
        return $this->actingAs($user)->post('/api/v1/documents', [
            'space' => 'client',
            'client_id' => $this->client->id,
            'document_type_id' => DocumentType::query()->where('code', $type)->value('id'),
            'exercise' => 2025,
            'document_date' => '2025-10-31',
            'label' => 'Piece '.$body,
            'files' => [UploadedFile::fake()->createWithContent('p.pdf', "%PDF-1.4\n% {$body}\n%%EOF\n")],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.0.id');
    }

    public function test_a_closed_exercise_is_proposed_then_confirmed_by_another_account(): void
    {
        $this->depositIn2025($this->ged, 'FACT-ACH', 'facture');
        $this->close();

        $this->act($this->ged, 'propose')->assertOk()
            ->assertJsonPath('data.proposal.by', 'Awa Traoré')
            ->assertJsonPath('data.can.confirm', false)
            ->assertJsonPath('data.can.withdraw', true);
        $this->act($this->ged, 'propose')->assertUnprocessable();

        // Double contrôle (A1) : l'auteur ne confirme pas sa propre proposition.
        $this->act($this->ged, 'confirm')->assertForbidden();
        $this->assertSame(0, $this->actingAs($this->ged)->getJson('/api/v1/archives/summary')->json('count'));
        $this->assertSame(1, $this->actingAs($this->director)->getJson('/api/v1/archives/summary')->json('count'));

        $this->act($this->director, 'confirm')->assertOk()
            ->assertJsonPath('data.status', 'archive')
            ->assertJsonPath('data.archived_by', 'Jean Kouassi')
            ->assertJsonPath('data.documents', 1);

        $this->assertSame(0, Folder::query()->where('client_id', $this->client->id)->withinPath($this->exercise->fresh()->folder->path)->where('is_read_only', false)->count());
        $log = AuditLog::query()->where('event', AuditEvent::ArchiveConfirmed->value)->sole();
        $this->assertSame('Awa Traoré', $log->details['proposed_by']);
        $this->assertSame(1, $log->details['documents']);
    }

    public function test_an_active_exercise_or_unfinished_documents_block_the_proposal(): void
    {
        $this->act($this->ged, 'propose')->assertUnprocessable()->assertJsonValidationErrors(['exercise' => 'clôturé']);

        $this->depositIn2025($this->ged, 'DECL-TVA', 'tva en attente');
        $this->close();

        $this->act($this->ged, 'propose')->assertUnprocessable()->assertJsonValidationErrors(['exercise' => '1 document(s)']);
        $this->actingAs($this->ged)->getJson('/api/v1/archives')->assertOk()->assertJsonPath('candidates.0.unfinished', 1);
    }

    public function test_a_proposal_is_withdrawn_by_its_author_or_refused_by_a_confirmer_with_a_reason(): void
    {
        $this->close();
        $this->act($this->ged, 'propose')->assertOk();

        $this->act($this->director, 'withdraw', ['reason' => 'Je retire cette proposition'])->assertForbidden();
        $this->act($this->ged, 'withdraw', ['reason' => 'Trop tôt'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->act($this->ged, 'withdraw', ['reason' => 'Contrôle fiscal annoncé'])->assertOk()->assertJsonPath('data.proposal', null);

        $this->act($this->ged, 'propose')->assertOk();
        $this->act($this->ged, 'refuse', ['reason' => 'Refus de ma propre proposition'])->assertForbidden();
        $this->act($this->director, 'refuse', ['reason' => 'Pièces justificatives à compléter'])->assertOk()->assertJsonPath('data.proposal', null);

        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::ArchiveWithdrawn->value)->count());
        $this->assertSame('Pièces justificatives à compléter', AuditLog::query()->where('event', AuditEvent::ArchiveRefused->value)->sole()->details['reason']);
    }

    public function test_an_archived_exercise_is_read_only_and_reopened_exceptionally(): void
    {
        $this->close();
        $this->act($this->ged, 'propose')->assertOk();
        $this->act($this->director, 'confirm')->assertOk();

        // Le dépôt dans un exercice archivé est refusé (dossiers en lecture seule).
        $this->actingAs($this->ged)->post('/api/v1/documents', [
            'space' => 'client', 'client_id' => $this->client->id,
            'document_type_id' => DocumentType::query()->where('code', 'FACT-ACH')->value('id'),
            'exercise' => 2025, 'document_date' => '2025-10-31', 'label' => 'Tardif',
            'files' => [UploadedFile::fake()->createWithContent('t.pdf', "%PDF-1.4\n% tardif\n%%EOF\n")],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->act($this->ged, 'reopen', ['reason' => 'court'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->act($this->ged, 'reopen', ['reason' => 'Correction demandée par le commissaire aux comptes'])->assertOk()
            ->assertJsonPath('data.status', 'cloture')
            ->assertJsonPath('data.proposal', null);

        $exercise = $this->exercise->fresh();
        $this->assertSame('Correction demandée par le commissaire aux comptes', $exercise->reopen_reason);
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::ArchiveReopened->value)->count());
    }

    public function test_access_follows_the_archive_permissions(): void
    {
        $this->close();
        $collaborator = $this->makeUser(RoleName::Collaborator);

        $this->actingAs($collaborator)->getJson('/api/v1/archives')->assertForbidden();
        $this->act($collaborator, 'propose')->assertForbidden();
        // Le Directeur confirme et rouvre mais ne propose pas (maquette).
        $this->act($this->director, 'propose')->assertForbidden();
        $this->actingAs($this->makeUser(RoleName::SuperAdmin))->getJson('/api/v1/archives')->assertForbidden();

        $list = $this->actingAs($this->director)->getJson('/api/v1/archives')->assertOk();
        $list->assertJsonPath('can', ['propose' => false, 'confirm' => true, 'reopen' => true]);
        $this->assertSame('KANGA DISTRIBUTION', $list->json('candidates.0.client.name'));
        $this->assertSame([], $list->json('archived'));
    }

    public function test_the_exercises_screen_shows_documents_and_archive_state(): void
    {
        $this->depositIn2025($this->ged, 'FACT-ACH', 'facture');
        $this->close();
        $this->act($this->ged, 'propose')->assertOk();

        $row = collect($this->actingAs($this->ged)->getJson('/api/v1/exercises')->assertOk()->json('data'))->firstWhere('id', $this->exercise->id);
        $this->assertSame(1, $row['documents_count']);
        $this->assertSame('propose', $row['archive']['state']);
        $this->assertSame('Awa Traoré', $row['archive']['by']);
    }
}
