<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Services\Organisation\DocumentValidationService;

/**
 * Accès aux documents (lot 3.2) : un document suit les droits de son dossier.
 *
 * - Consulter (fiche, visionneuse) : voir le dossier (portée du groupe, dossiers restreints).
 * - Télécharger : documents.download en plus.
 * - Déposer : documents.upload ; déplacer et ajouter une version : documents.edit.
 * - Compte de la plateforme : aucun accès au contenu (D4).
 */
class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        return ! $user->isPlatformAccount()
            && Folder::query()->accessibleTo($user)->whereKey($document->folder_id)->exists();
    }

    public function download(User $user, Document $document): bool
    {
        return $user->checkPermissionTo(PermissionName::DocumentsDownload->value) && $this->view($user, $document);
    }

    public function create(User $user): bool
    {
        return ! $user->isPlatformAccount() && $user->checkPermissionTo(PermissionName::DocumentsUpload->value);
    }

    public function move(User $user, Document $document): bool
    {
        return $user->checkPermissionTo(PermissionName::DocumentsEdit->value) && $this->view($user, $document)
            && $this->unlocked($user, $document);
    }

    /**
     * Métadonnées (INC-07, décisions L1 à L3) : date, tiers, libellé, montant. Document validé :
     * son valideur ou le Responsable GED (settings.documentary) seulement ; sinon documents.edit.
     */
    public function updateMetadata(User $user, Document $document): bool
    {
        if (! $this->view($user, $document)) {
            return false;
        }

        if ($document->status === Document::STATUS_APPROVED) {
            return $document->validator_id === $user->id || $user->checkPermissionTo(PermissionName::SettingsDocumentary->value);
        }

        return $user->checkPermissionTo(PermissionName::DocumentsEdit->value);
    }

    /**
     * Document validé (décision L3) : déplacement et corbeille réservés au Responsable GED et à
     * l'Administrateur de compagnie (settings.documentary), avec un motif obligatoire.
     */
    private function unlocked(User $user, Document $document): bool
    {
        return $document->status !== Document::STATUS_APPROVED || $user->checkPermissionTo(PermissionName::SettingsDocumentary->value);
    }

    /**
     * Nouvelle version depuis la fiche (lot 3.3) : documents.edit, comme le déplacement.
     */
    public function addVersion(User $user, Document $document): bool
    {
        return $user->checkPermissionTo(PermissionName::DocumentsEdit->value) && $this->view($user, $document);
    }

    /**
     * Soumettre un brouillon : son déposant, avec documents.submit.
     */
    public function submit(User $user, Document $document): bool
    {
        return $document->status === Document::STATUS_DRAFT
            && $document->depositor_id === $user->id
            && $user->checkPermissionTo(PermissionName::DocumentsSubmit->value)
            && $this->view($user, $document);
    }

    /**
     * Prendre en charge, approuver ou rejeter (décision du 30/11/2026) : documents.validate, document
     * du périmètre de validation, en attente ou en vérification, jamais son propre dépôt.
     */
    public function validate(User $user, Document $document): bool
    {
        return in_array($document->status, [Document::STATUS_PENDING, Document::STATUS_REVIEW], true)
            && ! DocumentValidationService::isOwnDeposit($document, $user)
            && Document::query()->validatableBy($user)->whereKey($document->id)->exists();
    }

    /**
     * Suppression logique et restauration depuis la corbeille (lot 3.6, MAN-04) : documents.delete.
     */
    public function delete(User $user, Document $document): bool
    {
        return $user->checkPermissionTo(PermissionName::DocumentsDelete->value) && $this->view($user, $document)
            && $this->unlocked($user, $document);
    }

    public function restore(User $user, Document $document): bool
    {
        return $this->delete($user, $document);
    }
}
