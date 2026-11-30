<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;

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
            && Folder::query()->visibleTo($user)->whereKey($document->folder_id)->exists();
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
        return $user->checkPermissionTo(PermissionName::DocumentsEdit->value) && $this->view($user, $document);
    }

    /**
     * Nouvelle version depuis la fiche (lot 3.3) : documents.edit, comme le déplacement.
     */
    public function addVersion(User $user, Document $document): bool
    {
        return $user->checkPermissionTo(PermissionName::DocumentsEdit->value) && $this->view($user, $document);
    }

    /**
     * Suppression logique et restauration depuis la corbeille (lot 3.6, MAN-04) : documents.delete.
     */
    public function delete(User $user, Document $document): bool
    {
        return $user->checkPermissionTo(PermissionName::DocumentsDelete->value) && $this->view($user, $document);
    }

    public function restore(User $user, Document $document): bool
    {
        return $this->delete($user, $document);
    }
}
