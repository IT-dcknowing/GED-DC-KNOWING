<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Gestion des délégations entre utilisateurs (collaborateur -> stagiaire).
 * Permet à un utilisateur de déléguer une opération à un autre utilisateur,
 * avec vérification des permissions via le système RoleName::permissions()
 * et PermissionName existant.
 */
class DelegationController extends Controller
{
    /*
     * Correctif du 30/11/2026 (décision L4) : la classe héritait d'un contrôleur inexistant et
     * appelait $this->middleware(), absent du contrôleur de base de Laravel 13. L'authentification
     * est portée par le groupe de routes. Les routes de délégation sont désactivées (routes/api.php).
     */

    /**
     * Créer une nouvelle délégation.
     *
     * POST /api/v1/delegations
     *
     * Corps de la requête :
     * - delegate_id: ID de l'utilisateur destinataire (stagiaire)
     * - operation: Chaîne identifiant l'opération à effectuer
     * - document_id: (optionnel) ID du document concerné
     * - expires_at: (optionnel) Date d'expiration au format YYYY-MM-DD
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $request->validate([
            'delegate_id' => ['required', 'exists:users,id'],
            'operation' => ['required', 'string'],
            'document_id' => ['nullable', 'exists:documents,id'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $delegate = User::findOrFail($request->delegate_id);
        $user = $request->user();

        // 1. Vérifier que l'utilisateur a la permission de créer des délégations
        if (! $user->canDelegateTo($delegate, $request->operation)) {
            return response()->json([
                'error' => "Vous n'avez pas le droit de déléguer cette opération au destinataire sélectionné.",
            ], 403);
        }

        // 2. Vérifier que le destinataire n'est pas soi-même
        if ($user->id === $delegate->id) {
            return response()->json([
                'error' => 'Vous ne pouvez pas vous déléguer à vous-même.',
            ], 400);
        }

        // 3. Créer la délégation
        $delegation = new Delegation([
            'user_id' => $user->id,
            'delegate_id' => $delegate->id,
            'operation' => $request->operation,
            'document_id' => $request->document_id,
            'expires_at' => $request->expires_at,
            'status' => 'pending',
        ]);
        $delegation->save();

        return response()->json([
            'message' => 'Délégation créée avec succès.',
            'delegation' => $delegation->load(['delegator', 'delegatee']),
        ], 201);
    }

    /**
     * Lister les délégations en attente pour l'utilisateur connecté.
     *
     * GET /api/v1/delegations/my-pending
     *
     * Retourne les délégations où l'utilisateur connecté est le délégataire
     * et dont le statut est 'pending'.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function myPending(Request $request)
    {
        $user = $request->user();

        $delegations = Delegation::where('delegate_id', $user->id)
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'delegations' => $delegations->map(function ($delegation) {
                return [
                    'id' => $delegation->id,
                    'delegator_name' => $delegation->delegator?->name,
                    'operation' => $delegation->operation,
                    'document_id' => $delegation->document_id,
                    'expires_at' => $delegation->expires_at,
                    'status' => $delegation->status,
                    'created_at' => $delegation->created_at,
                ];
            }),
        ]);
    }

    /**
     * Exécuter une opération déléguée.
     *
     * POST /api/v1/delegations/{id}/execute
     *
     * Le stagiaire (ou utilisateur délégué) exécute l'opération qui lui a été confiée.
     * Le système vérifie :
     * - Que la délégation existe et est valide (status=pending, non expirée)
     * - Que l'utilisateur connecté est bien le destinataire (delegate_id)
     * - Que le destinataire a l'habilitation pour cette opération
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function execute(Request $request, $id)
    {
        $delegation = Delegation::findOrFail($id);
        $user = $request->user();

        // 1. Vérifier que l'utilisateur connecté est bien le destinataire
        if ($user->id !== $delegation->delegate_id) {
            return response()->json([
                'error' => 'Vous n\'êtes pas autorisé à exécuter cette délégation.',
            ], 403);
        }

        // 2. Vérifier que la délégation est toujours valide
        if (! $delegation->isActive()) {
            return response()->json([
                'error' => 'Cette délégation n\'est plus valide (expirée ou déjà exécutée/annulée).',
            ], 400);
        }

        // 3. Vérifier que le destinataire a l'habilitation pour cette opération
        if (! $user->can($delegation->operation)) {
            return response()->json([
                'error' => "Vous n'avez pas l'habilitation nécessaire pour exécuter l'opération '{$delegation->operation}'.",
            ], 403);
        }

        try {
            // 4. Exécuter l'opération selon le type
            $result = $this->executeOperation($delegation, $user);

            // 5. Mettre à jour le statut de la délégation
            $delegation->status = 'executed';
            $delegation->save();

            // 6. Journaliser l'action via l'audit existant
            \App\AuditLog::create([
                'event' => \App\Enums\AuditEvent::DelegationExecuted,
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'meta' => [
                    'operation' => $delegation->operation,
                    'document_id' => $delegation->document_id,
                    'delegator_id' => $delegation->user_id,
                    'delegate_id' => $delegation->delegate_id,
                    'status' => 'executed',
                ],
                'actor' => $user,
            ]);

            return response()->json([
                'message' => 'Opération déléguée exécutée avec succès.',
                'delegation' => $delegation->load(['delegator', 'delegatee']),
                'result' => $result,
            ], 200);
        } catch (\Exception $e) {
            // En cas d'échec de l'opération, on peut laisser la délégation en 'pending'
            return response()->json([
                'error' => 'Erreur lors de l\'execution de l opération : ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Annuler une délégation.
     *
     * POST /api/v1/delegations/{id}/cancel
     *
     * Peut être annulé par le délégant (collaborateur) ou par un super-admin.
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancel(Request $request, $id)
    {
        $delegation = Delegation::findOrFail($id);
        $user = $request->user();

        // Vérifier les permissions d'annulation
        // Le délégant peut toujours annuler, ou un super-admin
        $canCancel = $user->id === $delegation->user_id; // délégant

        if (! $canCancel && ! $user->isSuperAdmin()) {
            return response()->json([
                'error' => 'Seul le délégant ou un super-admin peut annuler cette délégation.',
            ], 403);
        }

        $delegation->status = 'cancelled';
        $delegation->save();

        return response()->json([
            'message' => 'Délégation annulée avec succès.',
            'delegation' => $delegation->load(['delegator', 'delegatee']),
        ], 200);
    }

    /**
     * Exécuter l'opération spécifique selon sa nature.
     *
     * @param Delegation $delegation
     * @param User $user
     * @return mixed
     */
    protected function executeOperation(Delegation $delegation, User $user)
    {
        $operation = $delegation->operation;

        // Mapping des opérations vers les services correspondants
        // Ces appels utilisent les services déjà existants du projet

        // Pour l'instant, on retourne simplement le type selon la naming convention
        if (str_starts_with($operation, 'classify_document')) {
            return [
                'type' => 'classify_document',
                'operation' => $operation,
                'document_id' => $delegation->document_id,
            ];
        }

        // Opération par défaut
        return [
            'type' => 'unknown',
            'operation' => $operation,
        ];
    }
}