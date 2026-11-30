<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Donnée métier rattachée à une compagnie (étape A, isolation stricte, M2).
 *
 * - Filtre automatique : un compte ne voit que les lignes de sa compagnie ; un compte global
 *   (Super Administrateur) n'en voit aucune (pas d'accès au contenu, M1).
 * - À la création, la compagnie est celle du compte connecté si elle n'est pas fournie.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function ($model) {
            if ($model->company_id === null) {
                $model->company_id = CurrentCompany::idForNewRecord();
            }
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
