<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Droits par périmètre (lot 2.4, CDC section 6, Q-01).
 *
 * Autorisation exceptionnelle accordée à un utilisateur sur un périmètre
 * donné (client, dossier ou département), par le Super Administrateur
 * (permission access-grants.manage).
 *
 * Le périmètre est polymorphique : un grant peut viser un Client,
 * un Folder ou un Department.
 */
#[Fillable(['company_id', 'user_id', 'grantable_type', 'grantable_id', 'permission', 'created_by'])]
class AccessGrant extends Model
{
    use BelongsToCompany;

    public $timestamps = true;

    protected function casts(): array
    {
        return [
            'grantable_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\MorphTo
     */
    public function grantable()
    {
        return $this->morphTo();
    }

    /**
     * @return array{user_id: int, grantable_type: string, grantable_id: int, permission: string}
     */
    public function auditReference(): array
    {
        return [
            'user_id' => $this->user_id,
            'grantable_type' => $this->grantable_type,
            'grantable_id' => $this->grantable_id,
            'permission' => $this->permission,
        ];
    }
}
