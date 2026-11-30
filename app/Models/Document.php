<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Document déposé (lot 3.2, décisions D1 à D5, X3, X4).
 *
 * La fiche porte le type, le tiers, le libellé, le montant (FCFA, entier) et la date ; le
 * fichier est dans document_versions (un nouveau fichier crée une version). Suppression logique.
 */
#[Fillable([
    'company_id', 'space', 'client_id', 'folder_id', 'document_type_id', 'stored_name', 'label', 'tiers',
    'amount', 'document_date', 'status', 'current_version_id', 'versions_count', 'depositor_id',
])]
class Document extends Model
{
    use BelongsToCompany;

    public const STATUS_DEPOSITED = 'depose';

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
        $query->whereIn('folder_id', Folder::query()->visibleTo($user)->select('id'));
    }

    /**
     * @return array{id: int, name: string, folder_id: int}
     */
    public function auditReference(): array
    {
        return ['id' => $this->id, 'name' => $this->stored_name, 'folder_id' => $this->folder_id];
    }
}
