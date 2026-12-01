<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Exercice annuel d'un client (lot 2.3, CDC section 3, RG-06, décisions du 27/11/2026).
 *
 * Un exercice couvre toujours une année civile (Q-10). Il possède un dossier sous
 * B_EXERCICES avec les 7 rubriques : 1_Pieces, 2_Comptabilite, 3_Fiscal, 4_Social_Paie,
 * 5_CGA, 6_Missions, 7_Courriers_Honoraires.
 *
 * Statuts : actif, clôturé (lecture seule, réouverture motivée possible), archivé (lot 5.1).
 */
#[Fillable(['client_id', 'company_id', 'folder_id', 'annee', 'statut', 'date_cloture', 'cloture_par', 'created_by',
    'archive_proposed_by', 'archive_proposed_at', 'archived_by', 'archived_at'])]
class Exercise extends Model
{
    use BelongsToCompany;

    public const STATUT_ACTIF = 'actif';
    public const STATUT_CLOTURE = 'cloture';
    public const STATUT_ARCHIVE = 'archive';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'annee' => 'integer',
            'date_cloture' => 'date',
            'reopened_at' => 'datetime',
            'archive_proposed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Dossier de l'année sous B_EXERCICES.
     *
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cloturePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cloture_par');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    /**
     * @return BelongsTo<User, $this>
     */
    public function archiveProposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archive_proposed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /** Vrai si une proposition d'archivage attend sa confirmation. */
    public function hasArchiveProposal(): bool
    {
        return $this->statut === self::STATUT_CLOTURE && $this->archive_proposed_by !== null;
    }

    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActif(): bool
    {
        return $this->statut === self::STATUT_ACTIF;
    }

    public function isCloture(): bool
    {
        return $this->statut === self::STATUT_CLOTURE;
    }

    public function isArchive(): bool
    {
        return $this->statut === self::STATUT_ARCHIVE;
    }

    /**
     * Libellé affiché, repris de la maquette (EX_STATUS).
     */
    public function statutLabel(): string
    {
        return match ($this->statut) {
            self::STATUT_ACTIF => 'Actif',
            self::STATUT_CLOTURE => 'Clôturé',
            self::STATUT_ARCHIVE => 'Archivé, lecture seule',
            default => $this->statut,
        };
    }

    /**
     * Référence courte enregistrée dans le journal d'audit.
     *
     * @return array{id: int, client_id: int, client_code: string|null, annee: int, statut: string}
     */
    public function auditReference(): array
    {
        return [
            'id' => $this->id,
            'client_id' => $this->client_id,
            'client_code' => $this->client?->code,
            'annee' => $this->annee,
            'statut' => $this->statut,
        ];
    }

    /**
     * Exercices des clients visibles par un compte (même règle que la liste des clients).
     *
     * @param  Builder<Exercise>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereIn('client_id', Client::query()->visibleTo($user)->select('id'));
    }

    /**
     * @param  Builder<Exercise>  $query
     */
    public function scopeActif(Builder $query): void
    {
        $query->where('statut', self::STATUT_ACTIF);
    }

    /**
     * @param  Builder<Exercise>  $query
     */
    public function scopeAnnee(Builder $query, int $annee): void
    {
        $query->where('annee', $annee);
    }
}
