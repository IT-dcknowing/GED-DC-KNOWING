<?php

namespace Tests\Feature\Journal;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Journal d'activité (maquette : vJournal) : objet concerné, filtres, détail sans donnée
 * sensible, export CSV filtré et journalisé, accès réservé (journal.view).
 */
class ActivityJournalTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
    }

    private function log(AuditEvent $event, User $actor, array $details = [], bool $success = true, ?User $user = null): AuditLog
    {
        return app(AuditLogger::class)->log($event, $success, $user, details: $details, actor: $actor);
    }

    public function test_entries_show_the_category_the_author_and_the_target(): void
    {
        $director = $this->makeUser(RoleName::Director);
        $ged = $this->makeUser(RoleName::GedManager, ['name' => 'Awa Koné']);
        $this->log(AuditEvent::DocumentDeleted, $ged, [
            'document' => ['id' => 4, 'name' => '2026-03-31_CLI-0042_REL-BQ_SGBCI_Releve-mars.pdf', 'folder_id' => 9],
            'reason' => 'Doublon',
        ]);
        $this->log(AuditEvent::ClientCreated, $ged, ['client' => ['id' => 1, 'code' => 'CLI-0042', 'name' => 'KANGA DISTRIBUTION']]);

        $data = $this->actingAs($director)->getJson('/api/v1/admin/audit-logs')->assertOk()->json('data');

        $this->assertSame('Création de client', $data[0]['event']['label']);
        $this->assertSame('CLI-0042 · KANGA DISTRIBUTION', $data[0]['target']);
        $this->assertSame('organisation', $data[0]['category']['key']);
        $this->assertSame('Documents', $data[1]['category']['label']);
        $this->assertSame('2026-03-31_CLI-0042_REL-BQ_SGBCI_Releve-mars.pdf', $data[1]['target']);
        $this->assertSame('Awa Koné', $data[1]['actor']['name']);
        $this->assertSame('Doublon', $data[1]['details']['reason']);
    }

    public function test_filters_by_category_user_result_and_period(): void
    {
        $director = $this->makeUser(RoleName::Director);
        $ged = $this->makeUser(RoleName::GedManager);
        $other = $this->makeUser(RoleName::Collaborator);
        $this->log(AuditEvent::DocumentDeposited, $ged, ['document' => ['id' => 1, 'name' => 'a.pdf']]);
        $this->log(AuditEvent::DocumentDownloaded, $other, ['document' => ['id' => 1, 'name' => 'a.pdf']]);
        $this->log(AuditEvent::LoginFailed, $other, success: false);
        AuditLog::query()->where('event', AuditEvent::DocumentDeposited->value)->toBase()->update(['occurred_at' => '2026-01-15 10:00:00']);

        $get = fn (string $query) => $this->actingAs($director)->getJson('/api/v1/admin/audit-logs?'.$query)->assertOk()->json('data');

        $this->assertSame(['document.downloaded', 'document.deposited'], array_column(array_column($get('category=documents'), 'event'), 'key'));
        $this->assertSame(['auth.login.failed', 'document.downloaded'], array_column(array_column($get('user_id='.$other->id), 'event'), 'key'));
        $this->assertCount(1, $get('result=failure'));
        $this->assertSame(['document.deposited'], array_column(array_column($get('category=documents&from=2026-01-01&to=2026-01-31'), 'event'), 'key'));
        $this->actingAs($director)->getJson('/api/v1/admin/audit-logs?from=2026-02-01&to=2026-01-01')
            ->assertUnprocessable()->assertJsonValidationErrors(['to']);
    }

    public function test_sensitive_keys_are_never_returned(): void
    {
        $director = $this->makeUser(RoleName::Director);
        $this->log(AuditEvent::PasswordResetFailed, $director, ['token' => 'secret-token', 'reason' => 'expired']);

        $entry = $this->actingAs($director)->getJson('/api/v1/admin/audit-logs?event=auth.password.reset.failed')->json('data.0');

        $this->assertSame(['reason' => 'expired'], $entry['details']);
    }

    public function test_options_list_categories_events_and_company_users_only(): void
    {
        $director = $this->makeUser(RoleName::Director, ['name' => 'Directeur Test']);
        $otherCompany = Company::create(['code' => 'AUT', 'slug' => 'autre', 'name' => 'Autre cabinet', 'is_active' => true]);
        $stranger = User::factory()->create(['company_id' => $otherCompany->id, 'name' => 'Compte étranger']);

        $options = $this->actingAs($director)->getJson('/api/v1/admin/audit-logs/options')->assertOk()->json();

        $this->assertContains('Documents', array_column($options['categories'], 'label'));
        $this->assertContains('journal.exported', array_column($options['events'], 'key'));
        $this->assertContains('Directeur Test', array_column($options['users'], 'name'));
        $this->assertNotContains($stranger->name, array_column($options['users'], 'name'));
        $this->assertSame([], $options['companies']);
    }

    public function test_the_export_is_a_filtered_csv_and_is_logged(): void
    {
        $director = $this->makeUser(RoleName::Director);
        $ged = $this->makeUser(RoleName::GedManager, ['name' => 'Awa Koné']);
        $this->log(AuditEvent::DocumentDeleted, $ged, ['document' => ['id' => 4, 'name' => '=HYPERLINK("x").pdf'], 'reason' => 'Doublon']);
        $this->log(AuditEvent::ClientCreated, $ged, ['client' => ['id' => 1, 'code' => 'CLI-0042', 'name' => 'KANGA']]);

        $response = $this->actingAs($director)->get('/api/v1/admin/audit-logs/export?category=documents')->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('attachment; filename=journal-activite_DCK_', (string) $response->headers->get('Content-Disposition'));
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        // Fiche d'identité (02/12/2026) : l'organisation et la date d'export en tête du fichier.
        $this->assertStringStartsWith('"Journal d\'activité";', $lines[0]);
        $this->assertStringContainsString('DC-KNOWING', $lines[0]);
        $this->assertStringContainsString('Exporté le', $csv);
        $header = array_search(true, array_map(fn ($line) => str_starts_with($line, 'Horodatage;'), $lines), true);
        $this->assertIsInt($header);
        $rows = array_slice($lines, $header + 1);
        $this->assertCount(1, $rows);
        $this->assertStringStartsWith('Horodatage;Utilisateur;E-mail;Catégorie;Action', $lines[$header]);
        $this->assertStringContainsString('Suppression logique de document', $rows[0]);
        $this->assertStringContainsString(';"\'=HYPERLINK(""x"").pdf";', $rows[0]);
        $this->assertStringNotContainsString('KANGA', $csv);

        $export = AuditLog::query()->where('event', AuditEvent::JournalExported->value)->sole();
        $this->assertSame(1, $export->details['count']);
        $this->assertSame(['category' => 'documents'], $export->details['filters']);
        $this->assertSame($director->id, $export->actor_id);
    }

    public function test_access_is_reserved_to_the_journal_permission_and_to_the_company(): void
    {
        foreach ([RoleName::Collaborator, RoleName::DepartmentManager, RoleName::Intern, RoleName::Auditor] as $role) {
            $this->actingAs($this->makeUser($role))->getJson('/api/v1/admin/audit-logs')->assertForbidden();
        }
        $this->actingAs($this->makeUser(RoleName::Collaborator))->get('/api/v1/admin/audit-logs/export')->assertForbidden();

        $ged = $this->makeUser(RoleName::GedManager);
        $otherCompany = Company::create(['code' => 'AUT', 'slug' => 'autre', 'name' => 'Autre cabinet', 'is_active' => true]);
        $stranger = User::factory()->create(['company_id' => $otherCompany->id]);
        $this->log(AuditEvent::ClientCreated, $stranger, ['client' => ['id' => 9, 'code' => 'X', 'name' => 'Client étranger']]);

        $this->assertSame([], $this->actingAs($ged)->getJson('/api/v1/admin/audit-logs?event=admin.client.created')->json('data'));
    }
}
