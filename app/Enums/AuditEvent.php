<?php

namespace App\Enums;

/**
 * Événements enregistrés dans le journal d'audit (table audit_logs).
 */
enum AuditEvent: string
{
    case LoginSucceeded = 'auth.login.succeeded';
    case LoginFailed = 'auth.login.failed';
    case AccountLocked = 'auth.account.locked';
    case Logout = 'auth.logout';
    case PasswordChanged = 'auth.password.changed';
    case PasswordResetRequested = 'auth.password.reset.requested';
    case PasswordResetCompleted = 'auth.password.reset.completed';
    case PasswordResetFailed = 'auth.password.reset.failed';
    case UserCreated = 'admin.user.created';
    case UserUpdated = 'admin.user.updated';
    case UserDeactivated = 'admin.user.deactivated';
    case UserActivated = 'admin.user.activated';
    case UserPasswordReset = 'admin.user.password_reset';
    case UserUnlocked = 'admin.user.unlocked';
    case PrimaryTransferred = 'admin.user.primary_transferred';
    case DepartmentCreated = 'admin.department.created';
    case DepartmentUpdated = 'admin.department.updated';
    case DepartmentDeactivated = 'admin.department.deactivated';
    case DepartmentActivated = 'admin.department.activated';
    case DepartmentManagerRemoved = 'admin.department.manager_removed';
    case ClientCreated = 'admin.client.created';
    case ClientUpdated = 'admin.client.updated';
    case CompanyCreated = 'platform.company.created';
    case CompanyUpdated = 'platform.company.updated';
    case CompanyDeactivated = 'platform.company.deactivated';
    case CompanyActivated = 'platform.company.activated';
    case RoleCreated = 'admin.role.created';
    case RoleUpdated = 'admin.role.updated';
    case UserPermissionsUpdated = 'admin.user.permissions_updated';
    case CompanyLogoUpdated = 'admin.company.logo_updated';
    case CompanyLogoRemoved = 'admin.company.logo_removed';
    case FolderCreated = 'admin.folder.created';
    case FolderRenamed = 'admin.folder.renamed';
    case FolderMoved = 'admin.folder.moved';
    case FolderDeleted = 'admin.folder.deleted';
    case DocumentDeposited = 'document.deposited';
    case DocumentVersionAdded = 'document.version_added';
    case DocumentMoved = 'document.moved';
    case DocumentViewed = 'document.viewed';
    case DocumentDownloaded = 'document.downloaded';
    case DocumentDeleted = 'document.deleted';
    case DocumentRestored = 'document.restored';
    case DocumentAccessDenied = 'document.access_denied';
    case ExerciseCreated = 'admin.exercise.created';
    case ExerciseClosed = 'admin.exercise.closed';
    case ExerciseReopened = 'admin.exercise.reopened';
    case AccessGrantCreated = 'admin.access-grant.created';
    case AccessGrantRevoked = 'admin.access-grant.revoked';

    public function label(): string
    {
        return match ($this) {
            self::LoginSucceeded => 'Connexion réussie',
            self::LoginFailed => 'Connexion échouée',
            self::AccountLocked => 'Verrouillage de compte',
            self::Logout => 'Déconnexion',
            self::PasswordChanged => 'Modification du mot de passe',
            self::PasswordResetRequested => 'Demande de réinitialisation du mot de passe',
            self::PasswordResetCompleted => 'Réinitialisation du mot de passe',
            self::PasswordResetFailed => 'Réinitialisation du mot de passe refusée',
            self::UserCreated => 'Création de compte',
            self::UserUpdated => 'Modification de compte',
            self::UserDeactivated => 'Désactivation de compte',
            self::UserActivated => 'Activation de compte',
            self::UserPasswordReset => 'Mot de passe temporaire régénéré',
            self::PrimaryTransferred => 'Transmission du compte principal',
            self::UserUnlocked => 'Déverrouillage de compte',
            self::DepartmentCreated => 'Création de département',
            self::DepartmentUpdated => 'Modification de département',
            self::DepartmentDeactivated => 'Désactivation de département',
            self::DepartmentActivated => 'Activation de département',
            self::DepartmentManagerRemoved => 'Retrait automatique du responsable de département',
            self::ClientCreated => 'Création de client',
            self::ClientUpdated => 'Modification de client',
            self::CompanyCreated => 'Création de compagnie',
            self::CompanyUpdated => 'Modification de compagnie',
            self::CompanyDeactivated => 'Désactivation de compagnie',
            self::CompanyActivated => 'Réactivation de compagnie',
            self::RoleCreated => 'Création de groupe',
            self::RoleUpdated => 'Modification de groupe',
            self::UserPermissionsUpdated => 'Modification des habilitations supplémentaires',
            self::CompanyLogoUpdated => 'Logo de la compagnie importé ou remplacé',
            self::CompanyLogoRemoved => 'Logo de la compagnie retiré',
            self::FolderCreated => 'Création de dossier',
            self::FolderRenamed => 'Renommage de dossier',
            self::FolderMoved => 'Déplacement de dossier',
            self::FolderDeleted => 'Suppression de dossier',
            self::DocumentDeposited => 'Dépôt de document',
            self::DocumentVersionAdded => 'Nouvelle version de document',
            self::DocumentMoved => 'Déplacement de document',
            self::DocumentViewed => 'Consultation de document',
            self::DocumentDownloaded => 'Téléchargement de document',
            self::DocumentDeleted => 'Suppression logique de document',
            self::DocumentRestored => 'Restauration de document',
            self::DocumentAccessDenied => 'Accès refusé à un document',
            self::ExerciseCreated => 'Création d\'exercice',
            self::ExerciseClosed => 'Clôture d\'exercice',
            self::ExerciseReopened => 'Réouverture d\'exercice',
            self::AccessGrantCreated => 'Attribution d\'un droit d\'accès',
            self::AccessGrantRevoked => 'Suppression d\'un droit d\'accès',
        };
    }
}
