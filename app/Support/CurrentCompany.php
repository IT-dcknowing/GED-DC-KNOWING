<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Compagnie du compte connecté (étape A).
 */
final class CurrentCompany
{
    public static function hasUser(): bool
    {
        return Auth::hasUser();
    }

    /**
     * Compagnie du compte connecté ; null pour un compte global ou sans session.
     */
    public static function id(): ?int
    {
        $id = Auth::user()?->company_id;

        return $id === null ? null : (int) $id;
    }

    /**
     * Compagnie d'une nouvelle donnée métier quand le code ne l'a pas indiquée :
     * celle du compte connecté, ou la seule compagnie existante (installation à une compagnie).
     *
     * @throws LogicException si la compagnie ne peut pas être déterminée sans ambiguïté
     */
    public static function idForNewRecord(): int
    {
        if ($id = self::id()) {
            return $id;
        }

        $ids = Company::query()->limit(2)->pluck('id');

        if ($ids->count() === 1) {
            return (int) $ids->first();
        }

        throw new LogicException('La compagnie de cette donnée doit être indiquée explicitement.');
    }
}
