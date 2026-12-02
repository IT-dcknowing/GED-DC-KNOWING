<?php

namespace Tests\Feature\Auth;

use App\Enums\AuditEvent;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\LoginLockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\Concerns\InteractsWithAuth;
use Tests\TestCase;

/**
 * Accès du Super Administrateur (02/12/2026) : mot de passe défini par son titulaire sur le serveur,
 * saisi masqué, jamais journalisé ; aucun compte créé.
 */
class PlatformAdminPasswordCommandTest extends TestCase
{
    use InteractsWithAuth, RefreshDatabase;

    private const NEW_PASSWORD = 'NouveauSecret2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAuth();
    }

    public function test_the_platform_admin_sets_a_password_and_can_log_in(): void
    {
        $admin = $this->makeUser(RoleName::SuperAdmin, ['email' => 'principal@ged.test', 'must_change_password' => true, 'is_primary' => true]);
        LoginLockout::query()->create(['email_hash' => LoginLockout::hashEmail('principal@ged.test'), 'failed_attempts' => 5, 'locked_until' => now()->addMinutes(15)]);
        $users = \App\Models\User::query()->count();

        $this->artisan('ged:admin-password', ['email' => 'Principal@GED.test'])
            ->expectsQuestion('Nouveau mot de passe', self::NEW_PASSWORD)
            ->expectsQuestion('Confirmez le mot de passe', self::NEW_PASSWORD)
            ->expectsOutputToContain('Vous pouvez vous connecter')
            ->assertSuccessful();

        $admin->refresh();
        $this->assertFalse($admin->must_change_password);
        $this->assertSame($users, \App\Models\User::query()->count());
        $this->assertNull(LoginLockout::query()->find(LoginLockout::hashEmail('principal@ged.test')));

        $log = AuditLog::query()->where('event', AuditEvent::PlatformAdminPasswordSet)->firstOrFail();
        $this->assertStringNotContainsString(self::NEW_PASSWORD, json_encode($log->getAttributes()));

        // Connexion effective, avec tous les privilèges du rôle Super Administrateur.
        $this->attemptLogin('principal@ged.test', self::NEW_PASSWORD)->assertOk()
            ->assertJsonPath('data.role.key', RoleName::SuperAdmin->value)
            ->assertJsonPath('data.must_change_password', false);
        $expected = collect(RoleName::SuperAdmin->permissions())->map(fn ($p) => is_string($p) ? $p : $p->value)->sort()->values()->all();
        $this->assertSame($expected, $admin->getAllPermissions()->pluck('name')->sort()->values()->all());
    }

    public function test_only_an_existing_platform_admin_can_be_targeted(): void
    {
        $this->makeUser(RoleName::CompanyAdmin, ['email' => 'admin@ged.test']);

        $this->artisan('ged:admin-password', ['email' => 'admin@ged.test'])
            ->expectsOutputToContain('Aucun compte Super Administrateur')
            ->assertFailed();
        $this->artisan('ged:admin-password', ['email' => 'inconnu@ged.test'])->assertFailed();
    }

    public function test_a_different_confirmation_changes_nothing(): void
    {
        $admin = $this->makeUser(RoleName::SuperAdmin, ['email' => 'principal@ged.test']);
        $hash = $admin->password;

        $this->artisan('ged:admin-password', ['email' => 'principal@ged.test'])
            ->expectsQuestion('Nouveau mot de passe', self::NEW_PASSWORD)
            ->expectsQuestion('Confirmez le mot de passe', 'AutreSecret2026')
            ->assertFailed();

        $this->assertSame($hash, $admin->fresh()->password);
        $this->assertSame(0, AuditLog::query()->where('event', AuditEvent::PlatformAdminPasswordSet)->count());
    }
}
