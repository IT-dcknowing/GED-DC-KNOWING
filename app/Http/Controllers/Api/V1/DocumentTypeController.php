<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organisation\StoreDocumentTypeRequest;
use App\Http\Requests\Organisation\UpdateDocumentTypeRequest;
use App\Http\Resources\DocumentTypeResource;
use App\Models\DocumentType;
use App\Policies\DocumentTypePolicy;
use App\Services\Organisation\DocumentNamingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Types documentaires (lot 3.1, Q-07).
 *
 * Gestion des types de documents et de leurs catégories.
 * Écriture réservée à settings.documentary (Responsable GED).
 */
class DocumentTypeController extends Controller
{
    public function __construct(
        private readonly DocumentTypePolicy $policy,
        private readonly DocumentNamingService $naming,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', DocumentType::class);

        $types = DocumentType::query()
            ->with('category')
            ->orderBy('code')
            ->get();

        return DocumentTypeResource::collection($types);
    }

    public function show(DocumentType $documentType): DocumentTypeResource
    {
        Gate::authorize('view', $documentType);

        return new DocumentTypeResource($documentType->load('category'));
    }

    public function store(StoreDocumentTypeRequest $request): JsonResponse
    {
        Gate::authorize('create', DocumentType::class);

        $type = DocumentType::create($request->validated());

        return (new DocumentTypeResource($type->load('category')))
            ->additional(['message' => 'Type documentaire créé.'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateDocumentTypeRequest $request, DocumentType $documentType): DocumentTypeResource
    {
        Gate::authorize('update', $documentType);

        $documentType->update($request->validated());

        return new DocumentTypeResource($documentType->fresh('category'));
    }

    /**
     * Calcule un nom de fichier à partir des métadonnées (aperçu, sans stockage).
     * Utile pour le testeur de règle de nommage du responsable GED.
     */
    public function computeName(Request $request): JsonResponse
    {
        $data = $request->validate([
            'document_date' => ['required', 'date'],
            'client_code' => ['nullable', 'string', 'max:20'],
            'type_code' => ['required', 'string', 'max:10'],
            'tiers' => ['nullable', 'string', 'max:120'],
            'label' => ['required', 'string', 'max:160'],
            'extension' => ['nullable', 'string', 'max:10'],
        ]);

        // Décision X4 : AAAA-MM-JJ_CLIENT_TYPE_TIERS_LIBELLE.ext (CAB pour l'Espace Cabinet).
        $fileName = $this->naming->name(
            $data['document_date'],
            $data['client_code'] ?? DocumentNamingService::CABINET_OWNER,
            $data['type_code'],
            $data['tiers'] ?? null,
            $data['label'],
            $data['extension'] ?? 'pdf',
        );

        return response()->json(['file_name' => $fileName]);
    }
}
