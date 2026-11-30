<?php

namespace Tests\Feature\Auth;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Étape B, décision M4 : un Super Administrateur principal, global et protégé.
 */
class PrimarySuperAdminTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private User $primary;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();

        $this->primary = $this->makeUser(RoleName::SuperAdmin, ['name' => 'Principal', 'email' => 'principal@exemple.test']);
        $this->primary->forceFill(['is_primary' => true])->save();
        $this->other = $this->makeUser(RoleName::SuperAdmin, ['name' => 'Second', 'email' => 'second@exemple.test']);
    }

    public function test_the_primary_account_is_exposed_by_the_api(): void
    {
        $this->actingAs($this->primary)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.is_primary', true);
        $this->actingAs($this->other)->getJson("/api/v1/admin/users/{$this->primary->id}")
            ->assertOk()->assertJsonPath('data.is_primary', true);
    }

    public function test_another_super_administrator_cannot_deactivate_modify_or_reset_the_primary_account(): void
    {
        $this->actingAs($this->other)->postJson("/api/v1/admin/users/{$this->primary->id}/deactivate")
            ->assertUnprocessable()->assertJsonValidationErrors(['user' => 'ne peut pas être désactivé']);

        $this->actingAs($this->other)->patchJson("/api/v1/admin/users/{$this->primary->id}", ['name' => 'Renommé'])
            ->assertUnprocessable()->assertJsonValidationErrors(['user' => 'est protégé']);

        $this->actingAs($this->other)->postJson("/api/v1/admin/users/{$this->primary->id}/reset-password")
            ->assertUnprocessable()->assertJsonValidationErrors(['user' => 'est protégé']);

        $fresh = $this->primary->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertSame('Principal', $fresh->name);
        $this->assertSame(RoleName::SuperAdmin, $fresh->roleName());
    }

    public function test_the_primary_account_updates_its_own_details_but_never_its_role(): void
    {
        $this->actingAs($this->primary)->patchJson("/api/v1/admin/users/{$this->primary->id}", ['name' => 'Principal renommé'])
            ->assertOk()->assertJsonPath('data.name', 'Principal renommé');

        $this->actingAs($this->primary)->postJson("/api/v1/admin/users/{$this->primary->id}/deactivate")
            ->assertUnprocessable();
    }

    public function test_the_primary_status_is_transferred_with_password_confirmation(): void
    {
        $this->actingAs($this->primary)->postJson("/api/v1/admin/users/{$this->other->id}/transfer-primary", ['current_password' => 'Faux12345'])
            ->assertUnprocessable()->assertJsonValidationErrors(['current_password']);

        $this->actingAs($this->primary)->postJson("/api/v1/admin/users/{$this->other->id}/transfer-primary", ['current_password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.is_primary', true);

        $this->assertFalse($this->primary->fresh()->is_primary);
        $this->assertTrue($this->other->fresh()->is_primary);
        $this->assertSame(1, User::query()->where('is_primary', true)->count());

        $log = AuditLog::query()->where('event', AuditEvent::PrimaryTransferred->value)->sole();
        $this->assertSame('second@exemple.test', $log->details['to']['email']);

        // L'ancien compte principal n'est plus protégé.
        $this->actingAs($this->other)->postJson("/api/v1/admin/users/{$this->primary->id}/deactivate")->assertOk();
    }

    public function test_the_primary_status_only_goes_to_another_active_super_administrator(): void
    {
        $companyAdmin = $this->makeUser(RoleName::CompanyAdmin);
        $inactive = $this->makeUser(RoleName::SuperAdmin, ['is_active' => false]);

        foreach ([$companyAdmin, $inactive, $this->primary] as $target) {
            $this->actingAs($this->primary)->postJson("/api/v1/admin/users/{$target->id}/transfer-primary", ['current_password' => self::PASSWORD])
                ->assertUnprocessable()->assertJsonValidationErrors(['user']);
        }

        $this->assertTrue($this->primary->fresh()->is_primary);
    }

    public function test_only_the_primary_account_transfers_its_status(): void
    {
        $third = $this->makeUser(RoleName::SuperAdmin);

        $this->actingAs($this->other)->postJson("/api/v1/admin/users/{$third->id}/transfer-primary", ['current_password' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors(['user' => 'Seul le compte Super Administrateur principal']);
    }
}
