<?php

namespace App\Models;

use App\Enums\PermissionName;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Document déposé (lot 3.2, décisions D1 à D5, X3, X4).
 *
 * La fiche porte le type, le tiers, le libellé, le montant (FCFA, entier) et la date ; le
 * fichier est dans document_versions (un nouveau fichier crée une version). Suppression logique.
 */
#[Fillable([
    'company_id', 'space', 'client_id', 'folder_id', 'document_type_id', 'stored_name', 'label', 'tiers',
    'amount', 'document_date', 'status', 'current_version_id', 'versions_count', 'depositor_id',
    'validator_id', 'submitted_at', 'decided_at', 'reject_reason',
])]
class Document extends Model
{
    use BelongsToCompany;

    /** Type sans validation : classé directement (X3). */
    public const STATUS_DEPOSITED = 'depose';

    /** Circuit de validation (maquette : STATUS_META). */
    public const STATUS_DRAFT = 'brouillon';

    public const STATUS_PENDING = 'attente';

    public const STATUS_REVIEW = 'verification';

    public const STATUS_APPROVED = 'valide';

    public const STATUS_REJECTED = 'rejete';

    public const STATUS_LABELS = [
        self::STATUS_DEPOSITED => 'Déposé',
        self::STATUS_DRAFT => 'Brouillon',
        self::STATUS_PENDING => 'En attente',
        self::STATUS_REVIEW => 'En cours de vérification',
        self::STATUS_APPROVED => 'Validé',
        self::STATUS_REJECTED => 'Rejeté',
    ];

    /** Statuts du circuit de validation (tout sauf « Déposé »). */
    public const WORKFLOW_STATUSES = [self::STATUS_DRAFT, self::STATUS_PENDING, self::STATUS_REVIEW, self::STATUS_APPROVED, self::STATUS_REJECTED];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'document_date' => 'date',
            'versions_count' => 'integer',
            'deleted_at' => 'datetime',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Les documents supprimés (suppression logique) n'apparaissent nulle part.
        static::addGlobalScope('not_deleted', fn (Builder $query) => $query->whereNull('documents.deleted_at'));
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<DocumentType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function depositor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'depositor_id');
    }

    /**
     * @return HasMany<DocumentVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_number');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validator_id');
    }

    /**
     * @return HasMany<DocumentDecision, $this>
     */
    public function decisions(): HasMany
    {
        return $this->hasMany(DocumentDecision::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Vrai si le document suit le circuit de validation. */
    public function inWorkflow(): bool
    {
        return in_array($this->status, self::WORKFLOW_STATUSES, true);
    }

    /**
     * Auteur de la mise à la corbeille.
     *
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * @return BelongsTo<DocumentVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    /**
     * Documents rangés dans des dossiers visibles par le compte.
     *
     * @param  Builder<Document>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        // Lot 2.4 : dossiers accessibles (sans les parents vus pour la seule navigation).
        $query->whereIn('folder_id', Folder::query()->accessibleTo($user)->select('id'));
    }

    /**
     * Documents du périmètre de validation d'un compte (décision du 30/11/2026) : toute la compagnie
     * pour une portée « cabinet » (Directeur, Administrateur de compagnie), les clients de son
     * département pour une portée « département » (Responsable de département), rien sinon.
     * Les dossiers restreints (Direction, RH) restent filtrés par la visibilité.
     *
     * @param  Builder<Document>  $query
     */
    public function scopeValidatableBy(Builder $query, User $user): void
    {
        if ($user->isPlatformAccount() || ! $user->checkPermissionTo(PermissionName::DocumentsValidate->value)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->visibleTo($user);

        if ($user->hasCompanyWideScope()) {
            return;
        }

        if ($user->hasDepartmentScope() && $user->department_id !== null) {
            $query->where(fn (Builder $scope) => $scope
                // Cabinet : clients suivis par le département.
                ->where(fn (Builder $clients) => $clients->where('space', 'client')
                    ->whereIn('client_id', DB::table('client_department')->where('department_id', $user->department_id)->select('client_id')))
                // Entreprise (02/12/2026) : documents des dossiers du service.
                ->orWhere(fn (Builder $service) => $service->where('space', 'cabinet')
                    ->whereIn('folder_id', DB::table('folders')->where('department_id', $user->department_id)->select('id'))));

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * @return array{id: int, name: string, folder_id: int}
     */
    public function auditReference(): array
    {
        return ['id' => $this->id, 'name' => $this->stored_name, 'folder_id' => $this->folder_id];
    }
}
