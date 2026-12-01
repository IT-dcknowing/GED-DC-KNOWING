<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\DocumentVersionResource;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Services\Organisation\DocumentService;
use App\Services\Organisation\DocumentStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Documents de l'Explorateur (lot 3.2) : dépôt guidé, fiche, visionneuse, téléchargement, déplacement,
 * versions (lot 3.3).
 */
class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly DocumentStorageService $storage,
    ) {}

    /**
     * Dépôt d'un ou plusieurs fichiers (multipart/form-data).
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Document::class);

        $data = $request->validate([
            'space' => ['required', Rule::in(['client', 'cabinet'])],
            'client_id' => ['required_if:space,client', 'nullable', 'integer'],
            'document_type_id' => ['required', 'integer'],
            'exercise' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'folder_id' => ['nullable', 'integer'],
            'document_date' => ['required', 'date', 'before_or_equal:'.now()->addYear()->toDateString()],
            'tiers' => ['nullable', 'string', 'max:120'],
            'label' => ['nullable', 'string', 'max:160'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file'],
            // Type soumis à validation : « 0 » garde le dépôt en brouillon (soumis par défaut).
            'submit' => ['nullable', 'boolean'],
        ], [
            'client_id.required_if' => 'Choisissez le client.',
            'document_type_id.required' => 'Précisez le type de document.',
            'files.required' => 'Ajoutez au moins un fichier.',
            'files.max' => 'Vingt fichiers au plus par dépôt.',
        ]);

        $folder = $this->documents->resolveTarget($data, $request->user());
        $documents = $this->documents->deposit($folder, $data['files'], $data, $request->user());

        return response()->json([
            'data' => DocumentResource::collection(collect($documents)->each->load(['client', 'type', 'depositor', 'currentVersion'])),
            'folder_id' => $folder->id,
            'message' => count($documents).' document(s) déposé(s).',
        ], 201);
    }

    public function show(Document $document): DocumentResource
    {
        Gate::authorize('view', $document);

        return new DocumentResource($document->load(['client', 'type', 'depositor', 'currentVersion']));
    }

    /**
     * Visionneuse : fichier affiché dans le navigateur (formats sûrs uniquement).
     */
    public function preview(Request $request, Document $document): BinaryFileResponse|JsonResponse
    {
        Gate::authorize('view', $document);
        $version = $document->currentVersion;

        if ($version === null || ! DocumentStorageService::previewable($version->mime_type) || ! $this->storage->exists($version->storage_path)) {
            return response()->json(['message' => 'Aperçu indisponible pour ce format : téléchargez le document.', 'code' => 'PREVIEW_UNAVAILABLE'], 422);
        }

        $this->documents->logAccess($document, $request->user(), false);

        $headers = [
            'Content-Type' => $version->mime_type,
            'Content-Disposition' => 'inline; filename="'.addslashes($document->stored_name).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        // La visionneuse PDF intégrée du navigateur ne s'affiche pas dans un document « sandbox » :
        // la politique stricte s'applique aux images et au texte.
        if ($version->mime_type !== 'application/pdf') {
            $headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox";
        }

        return response()->file($this->storage->absolutePath($version->storage_path), $headers);
    }

    public function download(Request $request, Document $document): BinaryFileResponse|JsonResponse
    {
        Gate::authorize('download', $document);
        $version = $document->currentVersion;

        if ($version === null || ! $this->storage->exists($version->storage_path)) {
            return response()->json(['message' => 'Le fichier est introuvable.', 'code' => 'FILE_MISSING'], 404);
        }

        $this->documents->logAccess($document, $request->user(), true);

        return response()->download($this->storage->absolutePath($version->storage_path), $document->stored_name, [
            'Content-Type' => $version->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Métadonnées d'un document (INC-07, décisions L1 et L2) : date, tiers, libellé, montant.
     * Pas de nouvelle version ; le nom est recalculé ; journal avant et après.
     */
    public function update(Request $request, Document $document): DocumentResource
    {
        Gate::authorize('updateMetadata', $document);
        $data = $request->validate([
            'document_date' => ['sometimes', 'required', 'date', 'before_or_equal:'.now()->addYear()->toDateString()],
            'tiers' => ['sometimes', 'nullable', 'string', 'max:120'],
            'label' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'amount' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999999999999'],
        ], ['label.required' => 'Le libellé est obligatoire.']);

        $document = $this->documents->updateMetadata($document, $data, $request->user());

        return new DocumentResource($document->load(['client', 'type', 'depositor', 'validator', 'currentVersion']));
    }

    /**
     * Motif : obligatoire (10 caractères au moins) pour un document validé (décision L3).
     *
     * @return list<string>
     */
    private function reasonRules(Document $document): array
    {
        return $document->status === Document::STATUS_APPROVED
            ? ['required', 'string', 'min:10', 'max:300']
            : ['nullable', 'string', 'max:300'];
    }

    /**
     * @return array<string, string>
     */
    private function reasonMessages(): array
    {
        return [
            'reason.required' => 'Document validé : le motif est obligatoire.',
            'reason.min' => 'Le motif doit compter au moins 10 caractères.',
        ];
    }

    /**
     * Historique des versions, de la plus récente à la plus ancienne (lot 3.3).
     */
    public function versions(Document $document): AnonymousResourceCollection
    {
        Gate::authorize('view', $document);

        $versions = $document->versions()->with('uploader')->get()->each->setRelation('document', $document);

        return DocumentVersionResource::collection($versions);
    }

    /**
     * Nouvelle version depuis la fiche (lot 3.3, RG-09) : un fichier et une note obligatoire.
     */
    public function addVersion(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('addVersion', $document);

        $data = $request->validate([
            'file' => ['required', 'file'],
            'note' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'file.required' => 'Choisissez le fichier de la nouvelle version.',
            'note.required' => 'Décrivez brièvement la modification apportée.',
            'note.min' => 'La note de version doit compter au moins 5 caractères.',
        ]);

        $document = $this->documents->addVersion($document, $data['file'], $data['note'], $request->user());

        return response()->json([
            'data' => new DocumentResource($document->load(['client', 'type', 'depositor', 'currentVersion'])),
            'message' => 'Version '.$document->versions_count.' enregistrée.',
        ], 201);
    }

    /**
     * Téléchargement d'une version de l'historique (documents.download, journalisé).
     */
    public function downloadVersion(Request $request, Document $document, int $version): BinaryFileResponse|JsonResponse
    {
        Gate::authorize('download', $document);
        $item = $document->versions()->whereKey($version)->firstOrFail()->setRelation('document', $document);

        if (! $this->storage->exists($item->storage_path)) {
            return response()->json(['message' => 'Le fichier est introuvable.', 'code' => 'FILE_MISSING'], 404);
        }

        $this->documents->logAccess($document, $request->user(), true, $item);

        return response()->download($this->storage->absolutePath($item->storage_path), $this->versionFileName($item), [
            'Content-Type' => $item->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Nom du fichier d'une ancienne version : « _v2 » avant l'extension, pour ne pas la confondre
     * avec la version courante une fois téléchargée.
     */
    private function versionFileName(DocumentVersion $version): string
    {
        if ($version->id === $version->document->current_version_id) {
            return $version->stored_name;
        }

        return pathinfo($version->stored_name, PATHINFO_FILENAME).'_v'.$version->version_number.'.'.$version->extension;
    }

    /**
     * Suppression logique : le document part à la corbeille (lot 3.6).
     */
    public function destroy(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('delete', $document);
        $data = $request->validate(['reason' => $this->reasonRules($document)], $this->reasonMessages());

        $this->documents->trash($document, $request->user(), $data['reason'] ?? null);

        return response()->json(['message' => 'Document placé dans la corbeille.']);
    }

    /**
     * Restauration depuis la corbeille, dans le dossier d'origine (MAN-04).
     */
    public function restore(Request $request, int $id): DocumentResource
    {
        $document = Document::withoutGlobalScope('not_deleted')->whereNotNull('deleted_at')->findOrFail($id);
        Gate::authorize('restore', $document);

        $document = $this->documents->restore($document, $request->user());

        return new DocumentResource($document->load(['client', 'type', 'depositor', 'currentVersion']));
    }

    public function move(Request $request, Document $document): DocumentResource
    {
        Gate::authorize('move', $document);
        $data = $request->validate(['destination_id' => ['required', 'integer'], 'reason' => $this->reasonRules($document)], $this->reasonMessages());
        $destination = Folder::query()->findOrFail($data['destination_id']);

        $document = $this->documents->move($document, $destination, $request->user(), $data['reason'] ?? null);

        return new DocumentResource($document->load(['client', 'type', 'depositor', 'currentVersion']));
    }
}
