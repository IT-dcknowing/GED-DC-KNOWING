<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Enums\RoleName;
use App\Services\Organisation\PerimeterService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Client du cabinet (lot 2.1, RG-02 à RG-04).
 *
 * Le code est généré par le serveur (C2) et n'est jamais modifié (C4). Un client
 * n'est pas supprimé : il sera radié au lot 5.2, avec conservation de son code.
 */
#[Fillable([
    'code', 'name', 'legal_form', 'sector', 'tax_regime', 'rccm', 'dfe',
    'address', 'phone', 'email', 'contact_name', 'started_on', 'is_active', 'radiated_at',
    'company_id',
])]
class Client extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'started_on' => 'date',
            'is_active' => 'boolean',
            'radiated_at' => 'datetime',
        ];
    }

    /**
     * Départements qui suivent le client (RG-02). Un même dossier est partagé (RG-07).
     *
     * @return BelongsToMany<Department, $this>
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class)->withTimestamps();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Dossiers documentaires du client (lot 2.2). Le dossier racine porte le code client.
     *
     * @return HasMany<Folder, $this>
     */
    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    /**
     * Exercices annuels du client (lot 2.3).
     *
     * @return HasMany<Exercise, $this>
     */
    public function exercises(): HasMany
    {
        return $this->hasMany(Exercise::class);
    }

    /**
     * Clients visibles par un compte, selon la portée de son rôle (étape D) : toute la compagnie,
     * les clients de son département, ou aucun (accès explicites du lot 2.4).
     *
     * @param  Builder<Client>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        // Lot 2.4 : clients du rôle, plus ceux ouverts par des accès nominatifs, y compris les
        // clients dont seul un dossier est ouvert (navigation jusqu'à ce dossier).
        $this->applyPerimeter($query, $user, true);
    }

    /**
     * Clients entièrement ouverts (rôle, accès « client » ou « département ») : leurs dossiers et
     * leurs documents sont tous visibles.
     *
     * @param  Builder<Client>  $query
     */
    public function scopeFullyVisibleTo(Builder $query, User $user): void
    {
        $this->applyPerimeter($query, $user, false);
    }

    /**
     * @param  Builder<Client>  $query
     */
    private function applyPerimeter(Builder $query, User $user, bool $withFolderGrants): void
    {
        if ($user->hasCompanyWideScope()) {
            return;
        }

        $ids = PerimeterService::grantedClientIds($user);
        if ($withFolderGrants) {
            $ids = array_values(array_unique(array_merge($ids, PerimeterService::grantedFolders($user)->pluck('client_id')->map(fn ($id) => (int) $id)->all())));
        }
        $department = $user->department_id !== null && $user->hasDepartmentScope();

        if (! $department && $ids === []) {
            // Stagiaire, Auditeur sans accès nominatif : aucun client.
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $q) use ($department, $user, $ids) {
            if ($department) {
                $q->whereHas('departments', fn (Builder $d) => $d->whereKey($user->department_id));
            }
            if ($ids !== []) {
                $q->orWhereIn('clients.id', $ids);
            }
        });
    }

    /**
     * Référence courte enregistrée dans le journal d'audit.
     *
     * @return array{id: int, code: string, name: string}
     */
    public function auditReference(): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'name' => $this->name];
    }
}
