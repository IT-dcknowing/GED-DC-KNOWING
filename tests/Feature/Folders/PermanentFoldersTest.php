<?php

namespace Tests\Feature\Folders;

use App\Enums\RoleName;
use App\Models\Client;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\User;
use App\Services\Organisation\FolderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Dossiers permanents (maquette : vPermanent, décisions P6 à P8) : une ligne par client du
 * périmètre, rubriques de 00_PERMANENT avec leur nombre de documents, clients actifs par défaut.
 */
class PermanentFoldersTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private Department $compta;

    private Client $kanga;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        Storage::fake('local');

        $this->compta = Department::create(['code' => 'DEP-01', 'name' => 'Comptabilité', 'is_active' => true]);
        $social = Department::create(['code' => 'DEP-02', 'name' => 'Social', 'is_active' => true]);
        app(FolderService::class)->ensureCabinetTree();

        $this->kanga = $this->client('CLI-0042', 'KANGA DISTRIBUTION', $this->compta);
        $this->client('CLI-0050', 'ATLAS BTP', $social);
        $this->client('CLI-0060', 'ANCIEN CLIENT', $this->compta, false);
    }

    private function client(string $code, string $name, Department $department, bool $active = true): Client
    {
        $client = Client::create(['code' => $code, 'name' => $name, 'is_active' => $active]);
        $client->departments()->attach($department->id);
        app(FolderService::class)->createForClient($client);

        return $client;
    }

    private function deposit(User $user, string $type, string $body): void
    {
        $this->actingAs($user)->post('/api/v1/documents', [
            'space' => 'client',
            'client_id' => $this->kanga->id,
            'document_type_id' => DocumentType::query()->where('code', $type)->value('id'),
            'document_date' => '2026-01-10',
            'label' => 'Piece '.$body,
            'files' => [UploadedFile::fake()->createWithContent('p.pdf', "%PDF-1.4\n% {$body}\n%%EOF\n")],
        ], ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_each_client_shows_its_rubrics_with_their_document_count(): void
    {
        $ged = $this->makeUser(RoleName::GedManager);
        $statuts = DocumentType::query()->where('target', 'perm/jur')->value('code');
        $this->deposit($ged, $statuts, 'statuts');
        $this->deposit($ged, $statuts, 'rccm');

        $rows = $this->actingAs($ged)->getJson('/api/v1/permanent-folders')->assertOk()->json('data');

        $this->assertSame(['ATLAS BTP', 'KANGA DISTRIBUTION'], array_column(array_column($rows, 'client'), 'name'));
        $kanga = $rows[1];
        $this->assertSame(2, $kanga['documents']);
        $this->assertNotNull($kanga['last_update']);
        $this->assertNotNull($kanga['folder_id']);
        $this->assertSame(['01', '02', '03', '04', '05', '06'], array_column($kanga['rubrics'], 'code'));
        $this->assertSame(2, $kanga['rubrics'][0]['documents']);
        $this->assertSame(0, $kanga['rubrics'][1]['documents']);
        $this->assertSame(0, $rows[0]['documents']);
    }

    public function test_search_and_inactive_clients(): void
    {
        $ged = $this->makeUser(RoleName::GedManager);

        $this->assertSame(['KANGA DISTRIBUTION'], array_column(array_column($this->actingAs($ged)->getJson('/api/v1/permanent-folders?search=kanga')->json('data'), 'client'), 'name'));
        $this->assertSame(['CLI-0050'], array_column(array_column($this->actingAs($ged)->getJson('/api/v1/permanent-folders?search=0050')->json('data'), 'client'), 'code'));

        $all = $this->actingAs($ged)->getJson('/api/v1/permanent-folders?inactive=1')->json('data');
        $this->assertCount(3, $all);
        $this->assertFalse(collect($all)->firstWhere('client.code', 'CLI-0060')['client']['is_active']);
    }

    public function test_the_perimeter_and_the_profile_are_enforced(): void
    {
        $collaborator = $this->makeUser(RoleName::Collaborator, ['department_id' => $this->compta->id]);
        $this->assertSame(['KANGA DISTRIBUTION'], array_column(array_column($this->actingAs($collaborator)->getJson('/api/v1/permanent-folders')->json('data'), 'client'), 'name'));

        $this->actingAs($this->makeUser(RoleName::Intern))->getJson('/api/v1/permanent-folders')->assertForbidden();
        $this->actingAs($this->makeUser(RoleName::Auditor))->getJson('/api/v1/permanent-folders')->assertForbidden();
        $this->actingAs($this->makeUser(RoleName::SuperAdmin))->getJson('/api/v1/permanent-folders')->assertForbidden();
        $this->actingAs($collaborator)->getJson('/api/v1/auth/me')->assertJsonPath('data.role.scope', 'departement');
    }
}
