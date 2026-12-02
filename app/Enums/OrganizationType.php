<?php

namespace App\Enums;

/**
 * Nature d'une organisation utilisatrice de la GED (02/12/2026), choisie à sa création et non
 * modifiable : elle détermine l'arborescence, le référentiel, les services par défaut, le nommage,
 * les modules disponibles et les règles de validation.
 */
enum OrganizationType: string
{
    case Cabinet = 'cabinet';
    case Entreprise = 'entreprise';

    /** Modules propres à l'activité d'un cabinet (suivi de clients). */
    public const CABINET_MODULES = ['clients', 'exercises', 'permanent', 'archives', 'kyc'];

    public function label(): string
    {
        return match ($this) {
            self::Cabinet => 'Cabinet',
            self::Entreprise => 'Entreprise',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Cabinet => 'Suivi de clients : dossiers clients, dossiers permanents, exercices annuels, archives, départements du cabinet.',
            self::Entreprise => 'Organisation interne : documents par service, contrats, documents administratifs, financiers, juridiques et commerciaux.',
        };
    }

    /**
     * Modules activés : un module absent est masqué dans l'interface et refusé par l'API.
     *
     * @return list<string>
     */
    public function modules(): array
    {
        return match ($this) {
            self::Cabinet => self::CABINET_MODULES,
            self::Entreprise => ['services'],
        };
    }

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->modules(), true);
    }

    /** Nom de l'espace documentaire interne. */
    public function internalSpaceLabel(): string
    {
        return match ($this) {
            self::Cabinet => 'Espace Cabinet',
            self::Entreprise => 'Espace Entreprise',
        };
    }

    /**
     * Départements créés automatiquement avec l'organisation (modifiables ensuite).
     *
     * @return list<array{code: string, name: string}>
     */
    public function defaultDepartments(): array
    {
        return match ($this) {
            self::Cabinet => [
                ['code' => 'AUDIT', 'name' => 'Audit'],
                ['code' => 'COMPTA', 'name' => 'Comptabilité'],
                ['code' => 'JURIDIQUE', 'name' => 'Juridique'],
                ['code' => 'FISCAL', 'name' => 'Fiscal'],
                ['code' => 'SOCIAL', 'name' => 'Social'],
            ],
            self::Entreprise => [
                ['code' => 'DG', 'name' => 'Direction générale'],
                ['code' => 'FIN', 'name' => 'Finances'],
                ['code' => 'RH', 'name' => 'Ressources humaines'],
                ['code' => 'COM', 'name' => 'Commercial'],
                ['code' => 'JUR', 'name' => 'Juridique'],
                ['code' => 'ACH', 'name' => 'Achats'],
            ],
        };
    }
}
