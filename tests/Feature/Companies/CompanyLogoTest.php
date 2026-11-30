<?php

namespace Tests\Feature\Companies;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Étape C, décision M9 : logo par compagnie.
 */
class CompanyLogoTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private Company $dck;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
        Storage::fake('local');

        $this->dck = Company::query()->where('code', 'DCK')->sole();
        $this->other = Company::create(['name' => 'AUTRE CABINET', 'slug' => 'autre', 'code' => 'AUT', 'is_active' => true]);
    }

    private function logo(string $name = 'logo.png', int $size = 200): UploadedFile
    {
        return UploadedFile::fake()->image($name, $size, $size);
    }

    public function test_the_company_administrator_uploads_the_logo_and_every_member_sees_it(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);

        $response = $this->actingAs($admin)->post('/api/v1/company/logo', ['logo' => $this->logo()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'Logo enregistré.');

        $path = $this->dck->fresh()->logo_path;
        $this->assertStringStartsWith("logos/{$this->dck->id}/", $path);
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('/api/v1/company/logo?v=', $response->json('data.own_logo_url'));

        $member = $this->makeUser(RoleName::Collaborator);
        $this->actingAs($member)->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.company.logo_url', $this->dck->fresh()->ownLogoUrl());
        $this->actingAs($member)->get('/api/v1/company/logo')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::CompanyLogoUpdated->value)->count());
    }

    public function test_replacing_the_logo_deletes_the_previous_file(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);

        $this->actingAs($admin)->post('/api/v1/company/logo', ['logo' => $this->logo('a.png')], ['Accept' => 'application/json'])->assertOk();
        $first = $this->dck->fresh()->logo_path;

        $this->actingAs($admin)->post('/api/v1/company/logo', ['logo' => $this->logo('b.jpg')], ['Accept' => 'application/json'])->assertOk();
        $second = $this->dck->fresh()->logo_path;

        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
        $this->assertTrue(AuditLog::query()->where('event', AuditEvent::CompanyLogoUpdated->value)->latest('id')->first()->details['replaced']);
    }

    public function test_svg_oversized_and_tiny_images_are_refused(): void
    {
        $admin = $this->makeUser(RoleName::CompanyAdmin);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($admin)->post('/api/v1/company/logo', ['logo' => $svg], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['logo' => 'PNG, JPG ou WebP']);

        $big = UploadedFile::fake()->image('big.png', 300, 300)->size(3000);
        $this->actingAs($admin)->post('/api/v1/company/logo', ['logo' => $big], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['logo' => '2 Mo']);

        $this->actingAs($admin)->post('/api/v1/company/logo', ['logo' => $this->logo('tiny.png', 20)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['logo' => '64']);

        $this->assertNull($this->dck->fresh()->logo_path);
    }

    public function test_only_the_company_administrator_changes_the_logo_of_their_company(): void
    {
        foreach ([RoleName::Collaborator, RoleName::Director, RoleName::GedManager] as $role) {
            $this->actingAs($this->makeUser($role))
                ->post('/api/v1/company/logo', ['logo' => $this->logo()], ['Accept' => 'application/json'])
                ->assertForbidden();
        }

        // Un administrateur n'agit que sur sa propre compagnie.
        $this->actingAs($this->makeUser(RoleName::CompanyAdmin, ['company_id' => $this->other->id]))
            ->post('/api/v1/company/logo', ['logo' => $this->logo()], ['Accept' => 'application/json'])->assertOk();
        $this->assertNull($this->dck->fresh()->logo_path);
        $this->assertNotNull($this->other->fresh()->logo_path);
    }

    public function test_the_super_administrator_manages_the_logo_of_any_company(): void
    {
        $platform = $this->makeUser(RoleName::SuperAdmin);

        $this->actingAs($platform)->post("/api/v1/companies/{$this->other->id}/logo", ['logo' => $this->logo()], ['Accept' => 'application/json'])
            ->assertOk();
        $this->actingAs($platform)->getJson('/api/v1/companies')->assertOk()
            ->assertJsonPath('data.0.logo_url', $this->other->fresh()->logoUrl());
        $this->actingAs($platform)->get("/api/v1/companies/{$this->other->id}/logo")->assertOk();

        $this->actingAs($platform)->deleteJson("/api/v1/companies/{$this->other->id}/logo")->assertOk()->assertJsonPath('data.logo_url', null);
        $this->assertNull($this->other->fresh()->logo_path);
        $this->assertSame(1, AuditLog::query()->where('event', AuditEvent::CompanyLogoRemoved->value)->count());

        $this->actingAs($this->makeUser(RoleName::CompanyAdmin))
            ->post("/api/v1/companies/{$this->other->id}/logo", ['logo' => $this->logo()], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_a_company_without_logo_answers_not_found(): void
    {
        $this->actingAs($this->makeUser(RoleName::Collaborator))->getJson('/api/v1/company/logo')->assertNotFound();
        $this->actingAs($this->makeUser(RoleName::Collaborator))->getJson('/api/v1/auth/me')->assertJsonPath('data.company.logo_url', null);
    }
}
