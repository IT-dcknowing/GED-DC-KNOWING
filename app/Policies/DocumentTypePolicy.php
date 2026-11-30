<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\DocumentType;
use App\Models\User;

/**
 * Droits sur les types documentaires (lot 3.1).
 *
 * Écriture réservée à settings.documentary (Responsable GED et Super Administrateur).
 */
class DocumentTypePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DocumentType $documentType): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::SettingsDocumentary->value);
    }

    public function update(User $user, DocumentType $documentType): bool
    {
        return $user->hasPermissionTo(PermissionName::SettingsDocumentary->value);
    }

    public function delete(User $user, DocumentType $documentType): bool
    {
        return $user->hasPermissionTo(PermissionName::SettingsDocumentary->value);
    }
}
