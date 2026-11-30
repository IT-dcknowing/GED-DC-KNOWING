<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organisation\StoreAccessGrantRequest;
use App\Http\Resources\AccessGrantResource;
use App\Models\AccessGrant;
use App\Policies\AccessGrantPolicy;
use App\Services\Organisation\AccessGrantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Gestion des droits par périmètre (lot 2.4, CDC section 6, Q-01).
 *
 * Réservé au Super Administrateur (permission access-grants.manage).
 * Permet d'attribuer et de révoquer des autorisations exceptionnelles
 * sur un client, un dossier ou un département.
 */
class AccessGrantController extends Controller
{
    public function __construct(
        private readonly AccessGrantService $grants,
        private readonly AccessGrantPolicy $policy,
    ) {}

    /**
     * Liste des droits d'accès d'un utilisateur.
     */
    public function index(Request $request, AccessGrant $grant): AnonymousResourceCollection
    {
        $userId = $request->integer('user_id');

        Gate::authorize('viewAny', AccessGrant::class);

        $query = AccessGrant::query()
            ->with('user:id,name,email')
            ->with('creator:id,name');

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $grants = $query->orderByDesc('created_at')->paginate(25)->withQueryString();

        return AccessGrantResource::collection($grants);
    }

    /**
     * Attribue un droit d'accès sur un périmètre.
     */
    public function store(StoreAccessGrantRequest $request): JsonResponse
    {
        Gate::authorize('create', AccessGrant::class);

        $grant = $this->grants->grant($request->validated(), $request->user());

        return (new AccessGrantResource($grant->load('user')))
            ->additional(['message' => 'Droit d\'accès attribué.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Révoque un droit d'accès.
     */
    public function destroy(Request $request, AccessGrant $grant): JsonResponse
    {
        Gate::authorize('delete', $grant);

        $this->grants->revoke([
            'user_id' => $grant->user_id,
            'grantable_type' => $grant->grantable_type,
            'grantable_id' => $grant->grantable_id,
            'permission' => $grant->permission,
        ], $request->user());

        return response()->json(['message' => 'Droit d\'accès révoqué.']);
    }
}
