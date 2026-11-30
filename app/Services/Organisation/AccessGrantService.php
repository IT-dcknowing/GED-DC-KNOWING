<?php

namespace App\Services\Organisation;

use App\Enums\AuditEvent;
use App\Models\AccessGrant;
use App\Models\Client;
use App\Models\Department;
use App\Models\Folder;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des droits par périmètre (lot 2.4, CDC section 6, Q-01).
 *
 * Permet au Super Administrateur (permission access-grants.manage) d'attribuer
 * et de révoquer des autorisations exceptionnelles à un utilisateur sur un
 * périmètre donné (client, dossier ou département).
 *
 * Exemples d'usage :
 *  - un auditeur reçoit un accès en lecture sur un client spécifique ;
 * * un stagiaire reçoit un accès en dépôt sur un dossier spécifique.
 *
 * Règles :
 *  - un accès ne peut pas être dupliqué (unicité user + périmètre + permission) ;
 *  - toute attribution et suppression est journalisée (access.grant.created / access.grant.revoked).
 */
class AccessGrantService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Attribue un droit d'accès à un utilisateur sur un périmètre.
     *
     * @param  array{user_id: int, grantable_type: string, grantable_id: int, permission: string}  $data
     */
    public function grant(array $data, User $actor): AccessGrant
    {
        return DB::transaction(function () use ($data, $actor) {
            $user = User::query()->lockForUpdate()->findOrFail($data['user_id']);

            // Vérifie que le périmètre existe.
            $this->ensurePerimeterExists($data['grantable_type'], $data['grantable_id']);

            // Vérifie l'unicité (un droit par utilisateur, périmètre et permission).
            if (AccessGrant::query()
                ->where('user_id', $user->id)
                ->where('grantable_type', $data['grantable_type'])
                ->where('grantable_id', $data['grantable_id'])
                ->where('permission', $data['permission'])
                ->exists()
            ) {
                throw ValidationException::withMessages([
                    'permission' => 'Ce droit d\'accès est déjà attribué à cet utilisateur sur ce périmètre.',
                ]);
            }

            $grant = AccessGrant::create([
                'user_id' => $user->id,
                'grantable_type' => $data['grantable_type'],
                'grantable_id' => $data['grantable_id'],
                'permission' => $data['permission'],
                'created_by' => $actor->id,
            ]);

            $this->audit->log(
                AuditEvent::AccessGrantCreated,
                true,
                $user,
                null,
                ['grant' => $grant->auditReference(), 'granted_by' => $actor->id],
                actor: $actor,
            );

            return $grant->load('user');
        });
    }

    /**
     * Révoque un droit d'accès.
     *
     * @param  array{user_id: int, grantable_type: string, grantable_id: int, permission: string}  $data
     */
    public function revoke(array $data, User $actor): void
    {
        DB::transaction(function () use ($data, $actor) {
            $user = User::query()->findOrFail($data['user_id']);

            $deleted = AccessGrant::query()
                ->where('user_id', $user->id)
                ->where('grantable_type', $data['grantable_type'])
                ->where('grantable_id', $data['grantable_id'])
                ->where('permission', $data['permission'])
                ->delete();

            if (! $deleted) {
                throw ValidationException::withMessages([
                    'permission' => 'Aucun droit d\'accès correspondant n\'a été trouvé.',
                ]);
            }

            $this->audit->log(
                AuditEvent::AccessGrantRevoked,
                true,
                $user,
                null,
                ['grant' => $data, 'revoked_by' => $actor->id],
                actor: $actor,
            );
        });
    }

    /**
     * Retourne tous les droits d'accès d'un utilisateur.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, AccessGrant>
     */
    public function grantsForUser(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return AccessGrant::query()->where('user_id', $user->id)->with('user')->orderBy('created_at', 'desc')->get();
    }

    /**
     * Retourne tous les droits d'accès sur un périmètre donné.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, AccessGrant>
     */
    public function grantsOnPerimeter(string $grantableType, int $grantableId): \Illuminate\Database\Eloquent\Collection
    {
        return AccessGrant::query()
            ->where('grantable_type', $grantableType)
            ->where('grantable_id', $grantableId)
            ->with('user')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Vérifie que le périmètre cible existe.
     */
    private function ensurePerimeterExists(string $type, int $id): void
    {
        $exists = match ($type) {
            Client::class => Client::query()->whereKey($id)->exists(),
            Folder::class => Folder::query()->whereKey($id)->exists(),
            Department::class => Department::query()->whereKey($id)->exists(),
            default => false,
        };

        if (! $exists) {
            throw ValidationException::withMessages([
                'grantable_id' => 'Ce périmètre n\'existe pas.',
            ]);
        }
    }
}
