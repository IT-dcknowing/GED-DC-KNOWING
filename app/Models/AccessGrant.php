<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Accès nominatif (lot 2.4, décisions P1 à P5) : un compte, un périmètre (client, département ou
 * dossier d'un client), un mode (consultation, ou consultation et dépôt) et une date de fin
 * facultative. Les actions possibles restent celles du rôle du compte.
 *
 * La colonne historique « permission » reçoit le mode : elle garde l'unicité d'un accès par
 * compte, périmètre et mode.
 */
#[Fillable(['company_id', 'user_id', 'grantable_type', 'grantable_id', 'permission', 'mode', 'ends_on', 'created_by'])]
class AccessGrant extends Model
{
    use BelongsToCompany;

    public const TYPE_CLIENT = 'client';

    public const TYPE_DEPARTMENT = 'department';

    public const TYPE_FOLDER = 'folder';

    public const TYPES = [self::TYPE_CLIENT, self::TYPE_DEPARTMENT, self::TYPE_FOLDER];

    public const MODE_READ = 'consultation';

    public const MODE_DEPOSIT = 'depot';

    public const MODE_LABELS = [self::MODE_READ => 'Consultation', self::MODE_DEPOSIT => 'Consultation et dépôt'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['grantable_id' => 'integer', 'ends_on' => 'date'];
    }

    /**
     * Accès en cours : sans date de fin, ou dont la date de fin n'est pas dépassée.
     *
     * @param  Builder<AccessGrant>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString()));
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
     * @return array<string, mixed>
     */
    public function auditReference(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'type' => $this->grantable_type,
            'target_id' => $this->grantable_id,
            'mode' => $this->mode,
            'ends_on' => $this->ends_on?->toDateString(),
        ];
    }
}
