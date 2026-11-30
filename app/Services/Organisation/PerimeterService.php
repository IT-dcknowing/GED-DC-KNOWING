<?php

namespace App\Services\Organisation;

use App\Enums\RoleName;
use App\Models\AccessGrant;
use App\Models\Client;
use App\Models\Department;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Service de périmètre (lot 2.4, CDC section 6, Q-01).
 *
 * Calcule pour chaque utilisateur les clients, dossiers et départements
 * visibles et modifiables, en combinant :
 *  - le rôle de l'utilisateur (cabinet-wide ou département) ;
 *  - son département de rattachement ;
 *  - les autorisations exceptionnelles (access_grants) ;
 *  - l'héritage vers le bas de l'arborescence documentaire.
 *
 * Règles validées :
 *  - Rôles cabinet-wide (Super Admin, Directeur, Resp. GED) : voient tout le cabinet.
 *  - Responsable de Département et Collaborateur : voient les clients de leur département.
 *  - Stagiaire et Auditeur : aucun client par défaut, seulement via access_grants.
 *  - Héritage vers le bas de l'arborescence : un droit sur un dossier s'applique à ses enfants.
 *  - Espaces restreints fermés par défaut (déjà dans FolderService::visibleTo).
 *  - Lecture seule prioritaire sur tout droit (déjà dans FolderPolicy).
 */
class PerimeterService
{
    /**
     * Rôles qui voient tout le cabinet sans restriction de département.
     */
    private const CABINET_WIDE_ROLES = [
        RoleName::SuperAdmin,
        RoleName::CompanyAdmin,
        RoleName::Director,
        RoleName::GedManager,
    ];

    /**
     * Clients visibles par un utilisateur, selon son rôle, son département et ses access_grants.
     *
     * @return Collection<int, Client>
     */
    public function visibleClients(User $user): Collection
    {

        // Rôles cabinet-wide : tous les clients.
        if ($user->hasCompanyWideScope()) {
            return Client::query()->orderBy('name')->get();
        }

        // Département obligatoire : Collaborateur et Responsable de Département.
        if ($user->hasDepartmentScope()) {
            if (! $user->department_id) {
                return collect();
            }

            return Client::query()
                ->whereHas('departments', fn (Builder $q) => $q->whereKey($user->department_id))
                ->orderBy('name')
                ->get();
        }

        // Stagiaire et Auditeur : seuls les clients via access_grants.
        return $this->clientsFromAccessGrants($user);
    }

    /**
     * Dossiers visibles par un utilisateur, filtrés selon son rôle, son département
     * et ses access_grants, avec héritage vers le bas de l'arborescence.
     *
     * @return Collection<int, Folder>
     */
    public function visibleFolders(User $user): Collection
    {

        // Rôles cabinet-wide : tous les dossiers (sous réserve des espaces restreints déjà filtrés par FolderService).
        if ($user->hasCompanyWideScope()) {
            return Folder::query()->orderBy('path')->get();
        }

        // Département : les dossiers des clients de son département.
        if ($user->hasDepartmentScope()) {
            if (! $user->department_id) {
                return collect();
            }

            return Folder::query()
                ->whereHas('client.departments', fn (Builder $q) => $q->whereKey($user->department_id))
                ->orWhereIn('client_id', Client::query()
                    ->whereHas('departments', fn (Builder $q) => $q->whereKey($user->department_id))
                    ->pluck('id'))
                ->orderBy('path')
                ->get();
        }

        // Stagiaire et Auditeur : seuls les dossiers via access_grants.
        return $this->foldersFromAccessGrants($user);
    }

    /**
     * Départements visibles par un utilisateur.
     *
     * @return Collection<int, Department>
     */
    public function visibleDepartments(User $user): Collection
    {

        if ($user->hasCompanyWideScope()) {
            return Department::query()->orderBy('name')->get();
        }

        if ($user->hasDepartmentScope()) {
            if (! $user->department_id) {
                return collect();
            }

            return Department::query()->whereKey($user->department_id)->get();
        }

        return collect();
    }

    /**
     * Vérifie si un utilisateur a accès à un périmètre donné (client, dossier ou département)
     * pour une permission spécifique.
     *
     * L'accès est accordé si :
     *  - l'utilisateur a un droit cabinet-wide (rôle) sur le périmètre ;
     *  - ou l'utilisateur est rattaché au département du périmètre (pour les rôles départementaux) ;
     *  - ou un access_grant explicite existe.
     */
    public function canAccess(User $user, string $grantableType, int $grantableId, string $permission): bool
    {
        // Vérifie d'abord un access_grant explicite.
        if (AccessGrant::query()
            ->where('user_id', $user->id)
            ->where('grantable_type', $grantableType)
            ->where('grantable_id', $grantableId)
            ->where('permission', $permission)
            ->exists()
        ) {
            return true;
        }

        // Pour un client : vérifie le département de rattachement.
        if ($grantableType === Client::class) {
            $client = Client::query()->find($grantableId);
            if (! $client) {
                return false;
            }

            return $this->userCanAccessClient($user, $client);
        }

        // Pour un dossier : vérifie le client associé.
        if ($grantableType === Folder::class) {
            $folder = Folder::query()->find($grantableId);
            if (! $folder || ! $folder->client_id) {
                return false;
            }

            return $this->userCanAccessClient($user, $folder->client);
        }

        // Pour un département : vérifie le rattachement direct.
        if ($grantableType === Department::class) {
            return $user->department_id === $grantableId;
        }

        return false;
    }

    /**
     * Retourne les clients accessibles via access_grants pour un utilisateur.
     *
     * @return Collection<int, Client>
     */
    private function clientsFromAccessGrants(User $user): Collection
    {
        $grantIds = AccessGrant::query()
            ->where('user_id', $user->id)
            ->where('grantable_type', Client::class)
            ->pluck('grantable_id');

        return Client::query()->whereIn('id', $grantIds)->orderBy('name')->get();
    }

    /**
     * Retourne les dossiers accessibles via access_grants pour un utilisateur,
     * avec héritage vers le bas de l'arborescence.
     *
     * @return Collection<int, Folder>
     */
    private function foldersFromAccessGrants(User $user): Collection
    {
        $grants = AccessGrant::query()
            ->where('user_id', $user->id)
            ->where('grantable_type', Folder::class)
            ->get();

        $folders = collect();

        foreach ($grants as $grant) {
            $folder = Folder::query()->find($grant->grantable_id);
            if (! $folder) {
                continue;
            }

            // Héritage vers le bas : inclure le dossier et tous ses descendants.
            $descendants = $folder->descendants();
            $folders->push($folder);
            $folders = $folders->merge($descendants);
        }

        return $folders->unique('id')->sortBy('path');
    }

    /**
     * Vérifie si un utilisateur peut accéder à un client (rôle + département).
     */
    private function userCanAccessClient(User $user, Client $client): bool
    {

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        if ($user->hasDepartmentScope()) {
            return $user->department_id !== null
                && $client->departments()->whereKey($user->department_id)->exists();
        }

        return false;
    }
}
