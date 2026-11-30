<?php

namespace App\Models\Scopes;

use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtre par compagnie appliqué à chaque requête sur une donnée métier.
 *
 * Sans compte connecté (commandes, seeders, files d'attente), aucun filtre n'est appliqué :
 * le code concerné indique alors la compagnie explicitement.
 */
class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! CurrentCompany::hasUser()) {
            return;
        }

        $companyId = CurrentCompany::id();

        if ($companyId === null) {
            // Compte global : aucun accès au contenu des compagnies.
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('company_id'), $companyId);
    }
}
