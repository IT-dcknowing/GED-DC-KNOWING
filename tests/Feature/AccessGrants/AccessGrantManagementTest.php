<?php

namespace Tests\Feature\AccessGrants;

use App\Enums\RoleName;
use App\Models\AccessGrant;
use App\Models\Client;
use App\Models\Department;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Lot 2.4 : Droits par périmètre (access_grants).
 *
 * Règles testées :
 * - Attribution d'un droit d'accès (permission access-grants.manage)
 * - Refus sans la permission
 * - Révocation d'un droit d'accès
 * - Unicité (pas de doublon user + périmètre + permission)
 * - Un access_grant sur un client donne accès à ce client (ClientPolicy)
 * - Un access_grant sur un dossier donne accès à ce dossier (FolderPolicy)
 * - Journal d'audit des changements de droits
 */
class AccessGrantManagementTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private Department $compta;

    private Client $client;

    private Folder $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();

        $this->compta = Department::create(['code' => 'DEP-01', 'name' => 'Comptabilité', 'is_active' => true]);

        $this->client = Client::create([
            'code' => 'CLI-0001',
            'name' => 'CLIENT TEST',
            'is_active' => true,
        ]);
        $this->client->departments()->attach($this->compta->id);

        $this->folder = Folder::create([
            'parent_id' => null,
            'client_id' => $this->client->id,
            'name' => 'TEST-DOSSIER',
            'path' => 'TEST-DOSSIER',
            'depth' => 1,
            'level' => 1,
            'kind' => 'free',
            'is_restricted' => false,
            'is_read_only' => false,
            'is_system' => false,
            'created_by' => null,
        ]);
    }

    /* Attribution */

    public function test_super_administrator_can_grant_access_on_client(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated()
            ->assertJsonPath('data.permission', 'documents.download')
            ->assertJsonPath('data.user.id', $auditor->id);

        $this->assertDatabaseHas('access_grants', [
            'user_id' => $auditor->id,
            'grantable_type' => Client::class,
            'grantable_id' => $this->client->id,
            'permission' => 'documents.download',
        ]);
    }

    public function test_grant_access_requires_access_grants_manage_permission(): void
    {
        $collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);
        $auditor = $this->makeUser(RoleName::Auditor);

        $this->actingAs($collaborator)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->assertDatabaseMissing('access_grants', [
            'user_id' => $auditor->id,
        ]);
    }

    public function test_grant_access_duplicate_is_refused(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permission' => 'déjà attribué']);

        $this->assertDatabaseCount('access_grants', 1);
    }

    public function test_grant_access_on_nonexistent_perimeter_is_refused(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => 999999,
                'permission' => 'documents.download',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['grantable_id']);

        $this->assertDatabaseCount('access_grants', 0);
    }

    /* Révocation */

    public function test_super_administrator_can_revoke_access(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        $grant = AccessGrant::where('user_id', $auditor->id)->sole();

        $this->actingAs($admin)
            ->deleteJson('/api/v1/admin/access-grants/'.$grant->id)
            ->assertOk()
            ->assertJsonPath('message', 'Droit d\'accès révoqué.');

        $this->assertDatabaseMissing('access_grants', ['id' => $grant->id]);
    }

    public function test_revoke_nonexistent_grant_is_refused(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        // Crée un grant sur un autre client pour que l'URL existe mais le permission ne corresponde pas.
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        // Tente de révoquer une permission qui n'existe pas sur ce grant (via une requête DELETE sur le grant existant
        // mais avec des données de permission différentes - ce qui ne correspond pas à l'API actuelle).
        // L'API actuelle révoque par ID de grant, donc on teste la suppression d'un grant inexistant.
        $this->actingAs($admin)
            ->deleteJson('/api/v1/admin/access-grants/999999')
            ->assertNotFound();
    }

    /* Accès via ClientPolicy */

    public function test_access_grant_on_client_gives_access_to_client(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        // L'auditeur ne voit pas le client par défaut.
        $this->actingAs($auditor)
            ->getJson('/api/v1/clients/'.$this->client->id)
            ->assertForbidden();

        // Le super admin attribue un droit d'accès.
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        // L'auditeur voit maintenant le client.
        $this->actingAs($auditor)
            ->getJson('/api/v1/clients/'.$this->client->id)
            ->assertOk()
            ->assertJsonPath('data.code', 'CLI-0001');
    }

    /* Accès via FolderPolicy */

    public function test_access_grant_on_folder_gives_access_to_folder(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        // L'auditeur ne voit pas le dossier par défaut.
        $this->actingAs($auditor)
            ->getJson('/api/v1/folders/'.$this->folder->id)
            ->assertForbidden();

        // Le super admin attribue un droit d'accès sur le dossier.
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Folder::class,
                'grantable_id' => $this->folder->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        // L'auditeur voit maintenant le dossier.
        $this->actingAs($auditor)
            ->getJson('/api/v1/folders/'.$this->folder->id)
            ->assertOk()
            ->assertJsonPath('data.id', $this->folder->id);
    }

    public function test_access_grant_on_client_gives_access_to_its_folders(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        // Le super admin attribue un droit d'accès sur le client.
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        // L'auditeur voit maintenant les dossiers de ce client.
        $this->actingAs($auditor)
            ->getJson('/api/v1/folders/'.$this->folder->id)
            ->assertOk()
            ->assertJsonPath('data.id', $this->folder->id);
    }

    /* Journal d'audit */

    public function test_grant_and_revoke_are_journaled(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'admin.access-grant.created',
            'user_id' => $auditor->id,
        ]);

        $grant = AccessGrant::where('user_id', $auditor->id)->sole();

        $this->actingAs($admin)
            ->deleteJson('/api/v1/admin/access-grants/'.$grant->id)
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'admin.access-grant.revoked',
            'user_id' => $auditor->id,
        ]);
    }

    /* Listage */

    public function test_list_access_grants_filtered_by_user(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);
        $auditor = $this->makeUser(RoleName::Auditor);
        $other = $this->makeUser(RoleName::Collaborator);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $auditor->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/access-grants', [
                'user_id' => $other->id,
                'grantable_type' => Client::class,
                'grantable_id' => $this->client->id,
                'permission' => 'documents.download',
            ])
            ->assertCreated();

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/access-grants?user_id='.$auditor->id)
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame($auditor->id, $response->json('data.0.user.id'));
    }
}
