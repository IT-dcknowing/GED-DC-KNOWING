<?php

namespace App\Services\Organisation;

use App\Models\AccessGrant;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Périmètre d'un compte (lot 2.4, décisions P1 à P5 du 27/11/2026) : seule source de vérité pour
 * les listes, les fiches et les documents.
 *
 * - Portée « cabinet » (Directeur, Responsable GED, Administrateur) : toute la compagnie.
 * - Portée « département » (Responsable de département, Collaborateur) : les clients de son département.
 * - Accès nominatifs (access_grants) en plus, pour les bénéficiaires (Responsable de département,
 *   Collaborateur, Stagiaire, Auditeur) : un client, un département (ses clients) ou un dossier d'un
 *   client (et ses sous-dossiers, héritage vers le bas ; ses dossiers parents restent visibles pour
 *   la navigation, sans leurs documents).
 * - Mode « consultation » ou « consultation et dépôt » ; les actions restent celles du rôle.
 * - Un accès dont la date de fin est dépassée ne compte plus.
 */
class PerimeterService
{
    /**
     * Accès en cours d'un compte (sans dépendre du compte connecté : utilisable en ligne de commande).
     *
     * @return Collection<int, AccessGrant>
     */
    public static function grants(User $user): Collection
    {
        if ($user->isPlatformAccount() || $user->hasCompanyWideScope()) {
            return collect();
        }

        return AccessGrant::query()->withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('company_id', $user->company_id)
            ->active()
            ->get();
    }

    /**
     * Clients entièrement ouverts par des accès (client, ou clients d'un département).
     *
     * @param  string|null  $mode  limiter aux accès de ce mode
     * @return list<int>
     */
    public static function grantedClientIds(User $user, ?string $mode = null): array
    {
        $grants = self::grants($user)->when($mode, fn ($c) => $c->where('mode', $mode));
        $clients = $grants->where('grantable_type', AccessGrant::TYPE_CLIENT)->pluck('grantable_id');
        $departments = $grants->where('grantable_type', AccessGrant::TYPE_DEPARTMENT)->pluck('grantable_id');

        if ($departments->isNotEmpty()) {
            $clients = $clients->merge(DB::table('client_department')->whereIn('department_id', $departments)->pluck('client_id'));
        }

        return $clients->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Dossiers de clients ouverts par des accès « dossier » (avec leurs sous-dossiers).
     *
     * @return Collection<int, Folder>
     */
    public static function grantedFolders(User $user, ?string $mode = null): Collection
    {
        $ids = self::grants($user)->when($mode, fn ($c) => $c->where('mode', $mode))
            ->where('grantable_type', AccessGrant::TYPE_FOLDER)->pluck('grantable_id');

        return $ids->isEmpty() ? collect() : Folder::query()->withoutGlobalScopes()
            ->whereIn('id', $ids)->where('space', 'client')->get(['id', 'path', 'client_id']);
    }

    /**
     * Restreint une requête de dossiers aux sous-arborescences ouvertes par des accès « dossier ».
     *
     * @param  Builder<Folder>  $query
     * @param  Collection<int, Folder>  $folders
     */
    public static function whereWithinFolders(Builder $query, Collection $folders, bool $withAncestors): void
    {
        foreach ($folders as $granted) {
            $query->orWhere(function (Builder $q) use ($granted, $withAncestors) {
                $q->where('folders.client_id', $granted->client_id)->where(function (Builder $paths) use ($granted, $withAncestors) {
                    $paths->withinPath($granted->path);

                    if ($withAncestors) {
                        // Dossiers parents : visibles pour la navigation seulement.
                        $parts = explode('/', $granted->path);
                        $ancestors = [];
                        for ($i = 1; $i < count($parts); $i++) {
                            $ancestors[] = implode('/', array_slice($parts, 0, $i));
                        }
                        $paths->orWhereIn('folders.path', $ancestors);
                    }
                });
            });
        }
    }

    /**
     * Dépôt, nouvelle version, déplacement vers un dossier (P1) : le rôle décide des actions ; un
     * accès nominatif ne permet de déposer que s'il est en mode « consultation et dépôt ».
     */
    public static function canWrite(User $user, Folder $folder): bool
    {
        if ($user->isPlatformAccount()) {
            return false;
        }

        if ($folder->space === 'cabinet') {
            return $user->roleScope() !== 'nominatif';
        }

        if ($user->hasCompanyWideScope()) {
            return true;
        }

        if ($user->hasDepartmentScope() && $user->department_id !== null
            && DB::table('client_department')->where('client_id', $folder->client_id)->where('department_id', $user->department_id)->exists()) {
            return true;
        }

        if (in_array((int) $folder->client_id, self::grantedClientIds($user, AccessGrant::MODE_DEPOSIT), true)) {
            return true;
        }

        return self::grantedFolders($user, AccessGrant::MODE_DEPOSIT)->contains(
            fn (Folder $g) => (int) $g->client_id === (int) $folder->client_id
                && ($folder->path === $g->path || str_starts_with((string) $folder->path, $g->path.'/')),
        );
    }
}
