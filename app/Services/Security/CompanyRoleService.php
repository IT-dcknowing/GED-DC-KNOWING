<?php

namespace App\Services\Security;

use App\Enums\AuditEvent;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Company;
use App\Models\CompanyRolePermission;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Droits des groupes propres à chaque organisation (02/12/2026).
 *
 * L'Administrateur d'une organisation (habilitations.manage) coche ou décoche les droits d'un groupe
 * pour sa seule organisation ; le catalogue commun du Super Administrateur reste le modèle par défaut.
 * Le Super Administrateur et l'Administrateur d'organisation gardent des droits verrouillés, et les
 * droits de la plateforme ne sont jamais accordés à une organisation.
 *
 * Enregistré comme instance unique : les droits adaptés sont lus une fois par organisation et par
 * groupe, puis oubliés à chaque modification.
 */
class CompanyRoleService
{
    /** @var array<string, list<string>|null> */
    private array $cache = [];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Droits adaptés par l'organisation pour ce groupe ; null s'il garde ceux du catalogue.
     *
     * @return list<string>|null
     */
    public function override(int $companyId, Role $role): ?array
    {
        $key = $companyId.':'.$role->id;

        if (! array_key_exists($key, $this->cache)) {
            $row = CompanyRolePermission::query()->where('company_id', $companyId)->where('role_id', $role->id)->first();
            $this->cache[$key] = $row ? array_values($row->permissions) : null;
        }

        return $this->cache[$key];
    }

    /**
     * @param  list<string>  $permissions
     */
    public function customize(Company $company, Role $role, array $permissions, User $actor): void
    {
        $this->ensureCustomizable($role);
        $permissions = $this->validPermissions($permissions);
        $before = $this->override($company->id, $role) ?? $role->permissions->pluck('name')->all();

        CompanyRolePermission::query()->updateOrCreate(
            ['company_id' => $company->id, 'role_id' => $role->id],
            ['permissions' => $permissions, 'updated_by' => $actor->id],
        );
        $this->forget();

        $this->audit->log(AuditEvent::RoleCompanyPermissionsUpdated, true, details: [
            'company' => $company->auditReference(),
            'role' => $role->name,
            'added' => array_values(array_diff($permissions, $before)),
            'removed' => array_values(array_diff($before, $permissions)),
        ], actor: $actor, companyId: $company->id);
    }

    /**
     * Le groupe reprend les droits du catalogue commun dans cette organisation.
     */
    public function reset(Company $company, Role $role, User $actor): void
    {
        $deleted = CompanyRolePermission::query()->where('company_id', $company->id)->where('role_id', $role->id)->delete();
        $this->forget();

        if ($deleted > 0) {
            $this->audit->log(AuditEvent::RoleCompanyPermissionsReset, true, details: [
                'company' => $company->auditReference(),
                'role' => $role->name,
            ], actor: $actor, companyId: $company->id);
        }
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    private function ensureCustomizable(Role $role): void
    {
        $system = RoleName::tryFrom($role->name);

        if ($system?->isPlatformRole() || $system?->hasLockedPermissions()) {
            throw ValidationException::withMessages([
                'permissions' => 'Les droits de ce groupe sont verrouillés et ne se modifient pas.',
            ]);
        }
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function validPermissions(array $permissions): array
    {
        foreach ($permissions as $name) {
            $permission = PermissionName::tryFrom($name);

            if ($permission === null) {
                throw ValidationException::withMessages(['permissions' => "Permission inconnue : {$name}."]);
            }
            if ($permission->isPlatformOnly()) {
                throw ValidationException::withMessages([
                    'permissions' => "La permission « {$permission->label()} » est réservée à la plateforme.",
                ]);
            }
        }

        return array_values(array_unique($permissions));
    }
}
