<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\AccessGrant;
use App\Models\User;

/**
 * Droits sur les attributions d'accès (lot 2.4, CDC section 6).
 *
 * Seuls les Super Administrateurs (permission access-grants.manage) peuvent
 * attribuer et révoquer des droits par périmètre.
 */
class AccessGrantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::AccessGrantsManage->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::AccessGrantsManage->value);
    }

    public function delete(User $user, AccessGrant $grant): bool
    {
        return $user->hasPermissionTo(PermissionName::AccessGrantsManage->value);
    }
}
