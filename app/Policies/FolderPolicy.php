<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\AccessGrant;
use App\Models\Folder;
use App\Models\User;

/**
 * Droits sur les dossiers (lot 2.2).
 *
 * Consultation : l'arborescence suit la matrice validée le 25/11/2026 (espaces
 * restreints) et ClientPolicy pour les dossiers clients.
 * Accès exceptionnel via access_grants (lot 2.4) : un grant sur un dossier ou
 * sur son client associé donne accès à ce dossier.
 *
 * Création : permission folders.create, dossier parent accessible, non verrouillé,
 * hors modèle, et profondeur maximale de 4 niveaux (Q-05). Aucun dossier de
 * niveau 1 ou 2 n'est créé par un utilisateur (CDC 4.3).
 */
class FolderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Folder $folder): bool
    {
        // Logique existante : matrice d'accès et visibilité par client.
        if (Folder::query()->visibleTo($user)->whereKey($folder->getKey())->exists()) {
            return true;
        }

        // Accès exceptionnel via access_grant sur le dossier lui-même (lot 2.4).
        if (AccessGrant::query()
            ->where('user_id', $user->id)
            ->where('grantable_type', Folder::class)
            ->where('grantable_id', $folder->id)
            ->exists()
        ) {
            return true;
        }

        // Accès exceptionnel via access_grant sur le client associé au dossier.
        if ($folder->client_id && AccessGrant::query()
            ->where('user_id', $user->id)
            ->where('grantable_type', \App\Models\Client::class)
            ->where('grantable_id', $folder->client_id)
            ->exists()
        ) {
            return true;
        }

        return false;
    }

    public function create(User $user, Folder $parent): bool
    {
        return $user->hasPermissionTo(PermissionName::FoldersCreate->value)
            && $this->view($user, $parent)
            && ! $parent->is_read_only
            && $parent->kind !== \App\Enums\FolderKind::Inbox;
    }

    /**
     * Renommer, déplacer ou supprimer un dossier (décision X2) : folders.create et accès au dossier.
     */
    public function manage(User $user, Folder $folder): bool
    {
        return $user->hasPermissionTo(PermissionName::FoldersCreate->value) && $this->view($user, $folder);
    }
}
