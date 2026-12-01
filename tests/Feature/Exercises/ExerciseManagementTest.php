<?php

namespace Tests\Feature\Exercises;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Department;
use App\Models\Exercise;
use App\Models\Folder;
use App\Services\Organisation\ExerciseService;
use App\Services\Organisation\FolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Lot 2.3 : exercices annuels (décisions Q-10, MAN-05 et E1 à E4 du 27/11/2026).
 *
 * Les tests se placent le 27/11/2026 : l'année en cours est 2026.
 */
class ExerciseManagementTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private Department $compta;

    private Department $fiscal;

    private Client $client;

    private Client $otherClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        $this->travelTo(now()->setDate(2026, 11, 27)->setTime(10, 0));

        $this->compta = Department::create(['code' => 'DEP-01', 'name' => 'Comptabilité', 'is_active' => true]);
        $this->fiscal = Department::create(['code' => 'DEP-02', 'name' => 'Fiscalité', 'is_active' => true]);

        app(FolderService::class)->ensureReferenceTree();
        $this->client = $this->makeClient('CLI-0001', 'CLIENT COMPTA', $this->compta);
        $this->otherClient = $this->makeClient('CLI-0002', 'CLIENT FISCAL', $this->fiscal);
    }

    private function makeClient(string $code, string $name, Department $department, bool $active = true): Client
    {
        $client = Client::create(['code' => $code, 'name' => $name, 'is_active' => $active]);
        $client->departments()->attach($department->id);
        app(FolderService::class)->createForClient($client);

        return $client;
    }

    private function openExercise(Client $client, int $year): Exercise
    {
        return app(ExerciseService::class)->open($client, $year, null);
    }

    private function exerciseFolder(Client $client, int $year): ?Folder
    {
        return Folder::query()->where('client_id', $client->id)->where('model_key', 'ex')->where('name', 'EX_'.$year)->first();
    }

    /* ------------------------------------------------------------ création manuelle */

    public function test_creating_an_exercise_generates_its_folder_and_the_six_rubrics(): void
    {
        $this->actingAs($this->makeUser(RoleName::GedManager))
            ->postJson("/api/v1/clients/{$this->client->id}/exercises", ['annee' => 2025])
            ->assertCreated()
            ->assertJsonPath('data.annee', 2025)
            ->assertJsonPath('data.statut', 'actif')
            ->assertJsonPath('data.statut_label', 'Actif')
            ->assertJsonPath('data.documents_count', 0)
            ->assertJsonPath('data.archive', null)
            ->assertJsonPath('data.folder.is_read_only', false);

        $folder = $this->exerciseFolder($this->client, 2025);
        $this->assertNotNull($folder);
        $this->assertSame($folder->id, Exercise::query()->sole()->folder_id);
        $this->assertSame(
            ExerciseService::RUBRIQUES,
            Folder::query()->where('parent_id', $folder->id)->orderBy('position')->pluck('name')->all(),
        );

        $log = AuditLog::query()->where('event', AuditEvent::ExerciseCreated->value)->sole();
        $this->assertSame('manuel', $log->details['mode']);
        $this->assertSame(2025, $log->details['exercise']['annee']);
    }

    public function test_one_exercise_per_client_and_year(): void
    {
        $this->openExercise($this->client, 2025);

        $this->actingAs($this->makeUser(RoleName::GedManager))
            ->postJson("/api/v1/clients/{$this->client->id}/exercises", ['annee' => 2025])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['annee']);

        $this->assertSame(1, Exercise::query()->count());
    }

    public function test_a_future_year_is_never_created_by_hand(): void
    {
        $this->actingAs($this->makeUser(RoleName::GedManager))
            ->postJson("/api/v1/clients/{$this->client->id}/exercises", ['annee' => 2027])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['annee']);
    }

    public function test_a_department_manager_creates_exercises_only_for_the_clients_of_his_department(): void
    {
        $manager = $this->makeUser(RoleName::DepartmentManager, ['department_id' => $this->compta->id]);

        $this->actingAs($manager)
            ->postJson("/api/v1/clients/{$this->client->id}/exercises", ['annee' => 2024])
            ->assertCreated();

        $this->actingAs($manager)
            ->postJson("/api/v1/clients/{$this->otherClient->id}/exercises", ['annee' => 2024])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_collaborators_cannot_create_exercises(): void
    {
        $collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);

        $this->actingAs($collaborator)
            ->postJson("/api/v1/clients/{$this->client->id}/exercises", ['annee' => 2025])
            ->assertForbidden();

        $this->assertSame(0, Exercise::query()->count());
    }

    public function test_no_exercise_is_opened_for_a_radiated_client(): void
    {
        $radiated = $this->makeClient('CLI-0003', 'CLIENT RADIE', $this->compta, active: false);

        $this->actingAs($this->makeUser(RoleName::GedManager))
            ->postJson("/api/v1/clients/{$radiated->id}/exercises", ['annee' => 2025])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client']);
    }

    /* ------------------------------------------------------------ ouverture automatique */

    public function test_creating_a_client_opens_the_exercise_of_the_current_year(): void
    {
        $this->actingAs($this->makeUser(RoleName::GedManager))
            ->postJson('/api/v1/clients', ['name' => 'Nouveau client', 'department_ids' => [$this->compta->id]])
            ->assertCreated();

        $client = Client::query()->where('name', 'NOUVEAU CLIENT')->sole();
        $exercise = $client->exercises()->sole();

        $this->assertSame(2026, $exercise->annee);
        $this->assertNotNull($this->exerciseFolder($client, 2026));
        $this->assertSame(
            'automatique',
            AuditLog::query()->where('event', AuditEvent::ExerciseCreated->value)->sole()->details['mode'],
        );
    }

    public function test_the_yearly_command_opens_one_exercise_per_active_client_and_can_be_replayed(): void
    {
        $this->makeClient('CLI-0003', 'CLIENT RADIE', $this->compta, active: false);

        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(0, 5));

        $this->artisan('ged:exercises-open')->assertSuccessful();
        $this->artisan('ged:exercises-open')->assertSuccessful();

        $this->assertSame(2, Exercise::query()->where('annee', 2027)->count());
        $this->assertSame(0, Exercise::query()->whereHas('client', fn ($q) => $q->where('is_active', false))->count());
        $this->assertNotNull($this->exerciseFolder($this->client, 2027));
    }

    public function test_the_yearly_command_refuses_an_absurd_year(): void
    {
        $this->artisan('ged:exercises-open', ['--year' => 2040])->assertFailed();

        $this->assertSame(0, Exercise::query()->count());
    }

    public function test_the_command_is_scheduled_every_first_of_january(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'ged:exercises-open'));

        $this->assertNotNull($event);
        $this->assertSame('5 0 1 1 *', $event->expression);
    }

    /* ------------------------------------------------------------ clôture */

    public function test_closing_puts_the_year_folder_and_its_rubrics_in_read_only(): void
    {
        $exercise = $this->openExercise($this->client, 2025);
        $gedManager = $this->makeUser(RoleName::GedManager);

        $this->actingAs($gedManager)
            ->postJson("/api/v1/exercises/{$exercise->id}/cloture")
            ->assertOk()
            ->assertJsonPath('data.statut', 'cloture')
            ->assertJsonPath('data.date_cloture', '2026-11-27')
            ->assertJsonPath('data.cloture_par.id', $gedManager->id)
            ->assertJsonPath('data.folder.is_read_only', true);

        $folder = $this->exerciseFolder($this->client, 2025);
        $this->assertSame(26, Folder::query()->withinPath($folder->path)->where('is_read_only', true)->count());

        // Aucun dossier ne peut plus être créé dans l'exercice clôturé.
        $this->actingAs($gedManager)
            ->postJson('/api/v1/folders', ['parent_id' => $folder->id, 'name' => 'Inventaire'])
            ->assertForbidden();

        $log = AuditLog::query()->where('event', AuditEvent::ExerciseClosed->value)->sole();
        $this->assertSame($gedManager->id, $log->actor_id);
        $this->assertSame(26, $log->details['read_only_folders']);
    }

    public function test_the_current_year_cannot_be_closed_before_the_first_of_january(): void
    {
        $exercise = $this->openExercise($this->client, 2026);

        $this->actingAs($this->makeUser(RoleName::GedManager))
            ->postJson("/api/v1/exercises/{$exercise->id}/cloture")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['exercise']);

        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(8, 0));

        $this->actingAs($this->makeUser(RoleName::Director))
            ->postJson("/api/v1/exercises/{$exercise->id}/cloture")
            ->assertOk()
            ->assertJsonPath('data.statut', 'cloture');
    }

    public function test_an_exercise_cannot_be_closed_twice(): void
    {
        $exercise = $this->openExercise($this->client, 2025);
        $gedManager = $this->makeUser(RoleName::GedManager);

        $this->actingAs($gedManager)->postJson("/api/v1/exercises/{$exercise->id}/cloture")->assertOk();
        $this->actingAs($gedManager)
            ->postJson("/api/v1/exercises/{$exercise->id}/cloture")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['exercise']);
    }

    public function test_only_the_ged_manager_and_the_director_close_exercises(): void
    {
        $exercise = $this->openExercise($this->client, 2025);

        foreach ([RoleName::DepartmentManager, RoleName::Collaborator, RoleName::Intern, RoleName::Auditor] as $role) {
            $this->actingAs($this->makeUser($role, ['department_id' => $this->compta->id]))
                ->postJson("/api/v1/exercises/{$exercise->id}/cloture")
                ->assertForbidden();
        }

        $this->actingAs($this->makeUser(RoleName::Director))
            ->postJson("/api/v1/exercises/{$exercise->id}/cloture")
            ->assertOk();
    }

    /* ------------------------------------------------------------ réouverture */

    public function test_reopening_requires_a_reason_and_makes_the_folder_writable_again(): void
    {
        $exercise = $this->openExercise($this->client, 2025);
        $director = $this->makeUser(RoleName::Director);
        $this->actingAs($director)->postJson("/api/v1/exercises/{$exercise->id}/cloture")->assertOk();

        $this->actingAs($director)
            ->postJson("/api/v1/exercises/{$exercise->id}/reouverture", ['reason' => 'court'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($director)
            ->postJson("/api/v1/exercises/{$exercise->id}/reouverture", ['reason' => 'Écriture de régularisation demandée par le CGA'])
            ->assertOk()
            ->assertJsonPath('data.statut', 'actif')
            ->assertJsonPath('data.date_cloture', null)
            ->assertJsonPath('data.reopened_by.id', $director->id)
            ->assertJsonPath('data.reopen_reason', 'Écriture de régularisation demandée par le CGA')
            ->assertJsonPath('data.folder.is_read_only', false);

        $folder = $this->exerciseFolder($this->client, 2025);
        $this->assertSame(0, Folder::query()->withinPath($folder->path)->where('is_read_only', true)->count());

        $log = AuditLog::query()->where('event', AuditEvent::ExerciseReopened->value)->sole();
        $this->assertSame('Écriture de régularisation demandée par le CGA', $log->details['reason']);
        $this->assertSame('2026-11-27', $log->details['previous_closing']);
    }

    public function test_only_a_closed_exercise_can_be_reopened(): void
    {
        $exercise = $this->openExercise($this->client, 2025);

        $this->actingAs($this->makeUser(RoleName::GedManager))
            ->postJson("/api/v1/exercises/{$exercise->id}/reouverture", ['reason' => 'Motif suffisamment long'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['exercise']);
    }

    public function test_collaborators_cannot_reopen_an_exercise(): void
    {
        $exercise = $this->openExercise($this->client, 2025);
        $this->actingAs($this->makeUser(RoleName::GedManager))->postJson("/api/v1/exercises/{$exercise->id}/cloture")->assertOk();

        $this->actingAs($this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]))
            ->postJson("/api/v1/exercises/{$exercise->id}/reouverture", ['reason' => 'Motif suffisamment long'])
            ->assertForbidden();
    }

    /* ------------------------------------------------------------ consultation */

    public function test_the_list_only_shows_the_exercises_of_visible_clients(): void
    {
        $this->openExercise($this->client, 2025);
        $this->openExercise($this->client, 2026);
        $this->openExercise($this->otherClient, 2026);
        $collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);

        $this->actingAs($collaborator)
            ->getJson('/api/v1/exercises')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.annee', 2026)
            ->assertJsonPath('data.1.annee', 2025)
            ->assertJsonPath('data.0.client.code', 'CLI-0001')
            ->assertJsonPath('data.0.can.close', false)
            ->assertJsonPath('creatable_clients', []);

        $this->actingAs($this->makeUser(RoleName::Intern))
            ->getJson('/api/v1/exercises')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_the_list_is_sorted_by_client_then_year_and_can_be_filtered(): void
    {
        $this->openExercise($this->otherClient, 2026);
        $this->openExercise($this->client, 2025);
        $this->openExercise($this->client, 2026);
        $gedManager = $this->makeUser(RoleName::GedManager);

        $response = $this->actingAs($gedManager)->getJson('/api/v1/exercises')->assertOk();
        $this->assertSame(
            [['CLI-0001', 2026], ['CLI-0001', 2025], ['CLI-0002', 2026]],
            collect($response->json('data'))->map(fn ($e) => [$e['client']['code'], $e['annee']])->all(),
        );
        $response->assertJsonPath('years', [2026, 2025])
            ->assertJsonCount(2, 'creatable_clients')
            ->assertJsonPath('data.1.can.close', true)
            ->assertJsonPath('data.0.can.close', false);

        $this->actingAs($gedManager)->getJson('/api/v1/exercises?annee=2025')->assertJsonCount(1, 'data');
        $this->actingAs($gedManager)->getJson('/api/v1/exercises?search=fiscal')->assertJsonCount(1, 'data');
        $this->actingAs($gedManager)->getJson('/api/v1/exercises?search=%25')->assertJsonCount(0, 'data');
        $this->actingAs($gedManager)->getJson('/api/v1/exercises?statut=cloture')->assertJsonCount(0, 'data');
        $this->actingAs($gedManager)->getJson('/api/v1/exercises?statut=inconnu')->assertUnprocessable();
    }

    public function test_an_exercise_of_another_department_is_refused(): void
    {
        $exercise = $this->openExercise($this->otherClient, 2026);
        $collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);

        $this->actingAs($collaborator)->getJson("/api/v1/exercises/{$exercise->id}")->assertForbidden();
        $this->actingAs($collaborator)->getJson("/api/v1/clients/{$this->otherClient->id}/exercises")->assertForbidden();
    }

    public function test_the_exercises_of_a_client_are_listed_on_its_record(): void
    {
        $this->openExercise($this->client, 2024);
        $this->openExercise($this->client, 2026);

        $this->actingAs($this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]))
            ->getJson("/api/v1/clients/{$this->client->id}/exercises")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.annee', 2026);
    }

    public function test_a_session_is_required(): void
    {
        $this->getJson('/api/v1/exercises')->assertUnauthorized();
        $this->getJson("/api/v1/clients/{$this->client->id}/exercises")->assertUnauthorized();
    }
}
