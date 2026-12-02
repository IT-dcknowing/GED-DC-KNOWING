<?php

namespace App\Models;

use App\Enums\OrganizationType;
use App\Enums\RoleName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Compagnie utilisatrice de l'application (étape A, multi-compagnies).
 *
 * La table garde son nom d'origine `compagnies`. Une compagnie n'est jamais supprimée :
 * elle est désactivée, ce qui bloque la connexion de ses comptes.
 */
#[Fillable(['name', 'short_name', 'legal_form', 'slug', 'code', 'logo_path', 'coordinates', 'rccm', 'dfe', 'address', 'phone', 'email', 'signatory_name', 'signatory_title', 'is_active', 'storage_quota_gb', 'type'])]
class Company extends Model
{
    use HasFactory;

    protected $table = 'compagnies';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'storage_quota_gb' => 'integer', 'type' => OrganizationType::class];
    }

    /** Nature de l'organisation (cabinet ou entreprise), cabinet par défaut. */
    public function organizationType(): OrganizationType
    {
        return $this->type instanceof OrganizationType ? $this->type : OrganizationType::Cabinet;
    }

    public function hasModule(string $module): bool
    {
        return $this->organizationType()->hasModule($module);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Administrateurs de la compagnie (rôle « Administrateur de compagnie »).
     *
     * @return HasMany<User, $this>
     */
    public function administrators(): HasMany
    {
        return $this->hasMany(User::class)->role(RoleName::CompanyAdmin->value)->orderBy('name');
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /**
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * Versions de documents de la compagnie (quota de stockage, décision B4).
     *
     * @return HasMany<DocumentVersion, $this>
     */
    public function documentVersions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Adresse du logo pour le Super Administrateur (toutes les compagnies). Le paramètre de version
     * change à chaque modification de la compagnie : le navigateur recharge le nouveau logo.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? "/api/v1/companies/{$this->id}/logo?v={$this->updated_at?->timestamp}" : null;
    }

    /**
     * Adresse du logo pour les comptes de la compagnie (« ma compagnie »).
     */
    public function ownLogoUrl(): ?string
    {
        return $this->logo_path ? "/api/v1/company/logo?v={$this->updated_at?->timestamp}" : null;
    }

    /**
     * Adresse du cachet (Super Administrateur, toutes les compagnies).
     */
    public function stampUrl(): ?string
    {
        return $this->stamp_path ? "/api/v1/companies/{$this->id}/stamp?v={$this->updated_at?->timestamp}" : null;
    }

    /**
     * Adresse du cachet pour l'Administrateur de la compagnie (settings.manage) ; jamais diffusé aux autres comptes.
     */
    public function ownStampUrl(): ?string
    {
        return $this->stamp_path ? "/api/v1/company/stamp?v={$this->updated_at?->timestamp}" : null;
    }

    /**
     * Appellation courte (fiche d'identité, 02/12/2026) : le sigle, ou à défaut la raison sociale.
     */
    public function displayName(): string
    {
        return filled($this->short_name) ? (string) $this->short_name : (string) $this->name;
    }

    /**
     * Raison sociale complète : « ACME Industries (ACME), SARL ».
     */
    public function legalName(): string
    {
        $name = (string) $this->name;
        if (filled($this->short_name) && mb_strtolower((string) $this->short_name) !== mb_strtolower($name)) {
            $name .= ' ('.$this->short_name.')';
        }

        return filled($this->legal_form) ? $name.', '.$this->legal_form : $name;
    }

    /**
     * Lignes d'identité reprises dans les e-mails et les exports ; seules les informations renseignées.
     *
     * @return list<string>
     */
    public function identityLines(): array
    {
        $registration = array_filter([
            filled($this->rccm) ? 'RCCM '.$this->rccm : null,
            filled($this->dfe) ? 'DFE '.$this->dfe : null,
        ]);
        $contact = array_filter([$this->phone, $this->email], fn ($v) => filled($v));

        return array_values(array_filter([
            $this->legalName(),
            $registration ? implode(' · ', $registration) : null,
            filled($this->address) ? (string) $this->address : null,
            $contact ? implode(' · ', $contact) : null,
        ]));
    }

    /**
     * Signataire de l'organisation : « Awa Koné, Directrice générale » ; null s'il n'est pas renseigné.
     */
    public function signatory(): ?string
    {
        if (blank($this->signatory_name)) {
            return null;
        }

        return filled($this->signatory_title) ? $this->signatory_name.', '.$this->signatory_title : (string) $this->signatory_name;
    }

    /**
     * @return array{id: int, code: string|null, name: string}
     */
    public function auditReference(): array
    {
        return ['id' => $this->id, 'code' => $this->code, 'name' => $this->name];
    }
}
