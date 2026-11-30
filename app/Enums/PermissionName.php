<?php

namespace App\Enums;

/**
 * Actions protégées de la GED (ce que l'on peut faire).
 * Le périmètre (où on peut le faire : département, client, dossier) est géré séparément.
 *
 * Étape D (M3) : les permissions sont définies dans le code, chacune correspondant à un contrôle
 * réel de l'API, et classées par module. Les rôles se composent depuis l'interface à partir de ce catalogue.
 */
enum PermissionName: string
{
    case DocumentsUpload = 'documents.upload';
    case DocumentsEdit = 'documents.edit';
    case DocumentsDelete = 'documents.delete';
    case DocumentsSubmit = 'documents.submit';
    case DocumentsValidate = 'documents.validate';
    case DocumentsDownload = 'documents.download';
    case FoldersCreate = 'folders.create';
    case ClientsManage = 'clients.manage';
    case DepartmentsManage = 'departments.manage';
    case ExercisesCreate = 'exercises.create';
    case ExercisesClose = 'exercises.close';
    case ArchivesPropose = 'archives.propose';
    case ArchivesConfirm = 'archives.confirm';
    case ArchivesReopen = 'archives.reopen';
    case JournalView = 'journal.view';
    case CompaniesManage = 'companies.manage';
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case HabilitationsManage = 'habilitations.manage';
    case AccessGrantsManage = 'access-grants.manage';
    case SettingsManage = 'settings.manage';
    case SettingsDocumentary = 'settings.documentary';
    case SpaceDirection = 'espaces.direction';
    case SpaceHr = 'espaces.rh';
    case SpaceArchives = 'espaces.archives';
    case SpaceKyc = 'espaces.kyc';

    // Permissions délégation (section 6 cahier des charges)
    case DelegationCreate = 'delegation.create';
    case DelegationAccept = 'delegation.accept';
    case DelegationExecute = 'delegation.execute';
    case DelegationCancel = 'delegation.cancel';

    public function label(): string
    {
        return match ($this) {
            self::DocumentsUpload => 'Déposer des documents',
            self::DocumentsEdit => 'Modifier des documents',
            self::DocumentsDelete => 'Supprimer des documents',
            self::DocumentsSubmit => 'Soumettre des documents à validation',
            self::DocumentsValidate => 'Valider ou rejeter des documents',
            self::DocumentsDownload => 'Télécharger des documents',
            self::FoldersCreate => 'Créer des dossiers',
            self::ClientsManage => 'Gérer les clients',
            self::DepartmentsManage => 'Gérer les départements',
            self::CompaniesManage => 'Gérer les compagnies',
            self::ExercisesCreate => 'Créer des exercices annuels',
            self::ExercisesClose => 'Clôturer et rouvrir des exercices annuels',
            self::ArchivesPropose => 'Proposer un archivage',
            self::ArchivesConfirm => 'Confirmer un archivage',
            self::ArchivesReopen => 'Rouvrir un dossier archivé',
            self::JournalView => 'Consulter le journal d\'activité',
            self::UsersManage => 'Gérer les comptes utilisateurs',
            self::RolesManage => 'Gérer les groupes et leurs permissions',
            self::HabilitationsManage => 'Attribuer des habilitations supplémentaires',
            self::AccessGrantsManage => 'Attribuer des accès exceptionnels',
            self::SettingsManage => 'Gérer tous les paramètres',
            self::SettingsDocumentary => 'Gérer les paramètres documentaires',
            self::SpaceDirection => 'Accéder à la rubrique Direction du cabinet',
            self::SpaceHr => 'Accéder à la rubrique Ressources humaines du cabinet',
            self::SpaceArchives => 'Accéder à la rubrique Archives clients',
            self::SpaceKyc => 'Consulter les pièces KYC / LBC-FT des clients',
            self::DelegationCreate => 'Créer une délégation',
            self::DelegationAccept => 'Accepter une délégation',
            self::DelegationExecute => 'Exécuter une opération déléguée',
            self::DelegationCancel => 'Annuler une délégation',
        };
    }

    /**
     * Module fonctionnel de la permission (cadres de l'écran des groupes).
     */
    public function module(): string
    {
        return match ($this) {
            self::UsersManage, self::RolesManage, self::HabilitationsManage, self::AccessGrantsManage => 'Utilisateurs et groupes',
            self::CompaniesManage => 'Plateforme',
            self::ClientsManage, self::DepartmentsManage => 'Clients et départements',
            self::FoldersCreate, self::ExercisesCreate, self::ExercisesClose => 'Dossiers et exercices',
            self::DocumentsUpload, self::DocumentsEdit, self::DocumentsDelete, self::DocumentsSubmit,
            self::DocumentsValidate, self::DocumentsDownload => 'Gestion documentaire',
            self::SpaceDirection, self::SpaceHr, self::SpaceArchives, self::SpaceKyc => 'Espaces restreints',
            self::ArchivesPropose, self::ArchivesConfirm, self::ArchivesReopen => 'Archives',
            self::DelegationCreate, self::DelegationAccept, self::DelegationExecute, self::DelegationCancel => 'Délégations',
            self::JournalView, self::SettingsManage, self::SettingsDocumentary => 'Journal et paramètres',
        };
    }

    /**
     * Permissions de niveau plateforme : jamais attribuées à un compte de compagnie (M1, M3).
     */
    public function isPlatformOnly(): bool
    {
        return in_array($this, [self::CompaniesManage, self::RolesManage], true);
    }

    /**
     * Ordre d'affichage des modules.
     *
     * @return list<string>
     */
    public static function modules(): array
    {
        return [
            'Gestion documentaire', 'Dossiers et exercices', 'Clients et départements', 'Espaces restreints',
            'Archives', 'Délégations', 'Utilisateurs et groupes', 'Journal et paramètres', 'Plateforme',
        ];
    }
}
