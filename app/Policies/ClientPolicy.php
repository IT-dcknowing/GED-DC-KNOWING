<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\AccessGrant;
use App\Models\Client;
use App\Models\User;

/**
 * Droits sur les clients (lot 2.1, décisions C1 à C4 ; étape A : isolation par compagnie).
 *
 * Consultation, toujours limitée à la compagnie du compte : les rôles transverses voient toute
 * la compagnie ; le Responsable de Département et le Collaborateur voient les clients de leur
 * département (Q-14) ; le Stagiaire et l'Auditeur ne voient que les clients ouverts par un accès
 * exceptionnel (lot 2.4). Un compte global (Super Administrateur) ne voit aucun client (M1).
 *
 * Écriture : permission clients.manage, dans la compagnie du compte.
 */
class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Client $client): bool
    {
        if (! $this->sameCompany($user, $client)) {
            return false;
        }

        if ($this->seesAll($user)) {
            return true;
        }

        // Accès exceptionnel (lot 2.4).
        if (AccessGrant::query()
            ->where('user_id', $user->id)
            ->where('grantable_type', Client::class)
            ->where('grantable_id', $client->id)
            ->exists()
        ) {
            return true;
        }

        return $this->seesDepartmentScope($user)
            && $user->department_id !== null
            && $client->departments()->whereKey($user->department_id)->exists();
    }

    public function create(User $user): bool
    {
        return ! $user->isPlatformAccount() && $user->hasPermissionTo(PermissionName::ClientsManage->value);
    }

    public function update(User $user, Client $client): bool
    {
        return $this->sameCompany($user, $client) && $user->hasPermissionTo(PermissionName::ClientsManage->value);
    }

    /**
     * Vrai si le compte voit tous les clients de sa compagnie.
     */
    public function seesAll(User $user): bool
    {
        return $user->hasCompanyWideScope();
    }

    /**
     * Vrai si le compte est limité aux clients de son département (Q-14).
     */
    public function seesDepartmentScope(User $user): bool
    {
        return $user->hasDepartmentScope();
    }

    private function sameCompany(User $user, Client $client): bool
    {
        return $user->company_id !== null && (int) $user->company_id === (int) $client->company_id;
    }
}
