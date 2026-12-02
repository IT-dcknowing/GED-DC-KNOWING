<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Droits d'un groupe adaptés par une organisation (02/12/2026). Sans ligne pour la paire
 * (organisation, groupe), le groupe garde les droits du catalogue commun.
 *
 * @property list<string> $permissions
 */
#[Fillable(['company_id', 'role_id', 'permissions', 'updated_by'])]
class CompanyRolePermission extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }
}
