<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Document;
use App\Models\Folder;
use App\Models\User;
use App\Support\DocumentTree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Dossiers permanents (maquette : vPermanent, décisions P6 à P8 du 30/11/2026).
 *
 * Une ligne par client du périmètre : dossier 00_PERMANENT, ses rubriques avec leur nombre de
 * documents (visibles par le compte), total et dernière mise à jour. Clients actifs par défaut.
 * Accès : comptes de compagnie à portée cabinet ou département (pas le Stagiaire ni l'Auditeur).
 */
class PermanentFolderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureAccess($user);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'inactive' => ['nullable', 'boolean'],
        ]);
        $search = trim((string) ($data['search'] ?? ''));

        $clients = Client::query()->visibleTo($user)
            ->when(! $request->boolean('inactive'), fn ($q) => $q->where('is_active', true))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        // Trois requêtes pour toute la page (dossiers 00_PERMANENT, rubriques visibles, documents),
        // au lieu de trois par client (optimisation du 01/12/2026).
        $page = $clients->getCollection();
        $permanents = Folder::query()->whereIn('client_id', $page->pluck('id'))->where('model_key', DocumentTree::PERMANENT)->get()->keyBy('client_id');
        $folders = $permanents->isEmpty() ? collect() : Folder::query()->visibleTo($user)->whereIn('client_id', $permanents->keys())
            ->get(['id', 'parent_id', 'client_id', 'path', 'code', 'name'])
            ->filter(function (Folder $folder) use ($permanents) {
                $root = $permanents->get($folder->client_id);

                return $root !== null && ($folder->path === $root->path || str_starts_with($folder->path, $root->path.'/'));
            });
        $documents = $folders->isEmpty() ? collect() : Document::query()->visibleTo($user)->whereIn('folder_id', $folders->pluck('id'))->get(['id', 'folder_id', 'updated_at']);

        return response()->json([
            'data' => $page->map(fn (Client $client) => $this->present(
                $client,
                $permanents->get($client->id),
                $folders->where('client_id', $client->id),
                $documents,
            ))->values(),
            'meta' => [
                'current_page' => $clients->currentPage(),
                'last_page' => $clients->lastPage(),
                'per_page' => $clients->perPage(),
                'total' => $clients->total(),
                'from' => $clients->firstItem(),
                'to' => $clients->lastItem(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  \Illuminate\Support\Collection<int, Folder>  $folders  dossiers visibles de 00_PERMANENT du client
     * @param  \Illuminate\Support\Collection<int, Document>  $allDocuments  documents visibles de la page
     */
    private function present(Client $client, ?Folder $permanent, $folders, $allDocuments): array
    {
        $rubrics = [];
        $total = 0;
        $last = null;

        if ($permanent !== null) {
            $documents = $allDocuments->whereIn('folder_id', $folders->pluck('id'));
            $pathOf = $folders->pluck('path', 'id');
            $total = $documents->count();
            $last = $documents->max('updated_at');

            foreach ($folders->where('parent_id', $permanent->id)->sortBy(fn (Folder $f) => [$f->code ?? '99', $f->name]) as $rubric) {
                $rubrics[] = [
                    'id' => $rubric->id,
                    'code' => $rubric->code,
                    'name' => $rubric->name,
                    // Documents de la rubrique et de ses sous-dossiers.
                    'documents' => $documents->filter(function ($doc) use ($pathOf, $rubric) {
                        $path = $pathOf[$doc->folder_id] ?? '';

                        return $path === $rubric->path || str_starts_with($path, $rubric->path.'/');
                    })->count(),
                ];
            }
        }

        return [
            'client' => ['id' => $client->id, 'code' => $client->code, 'name' => $client->name, 'is_active' => (bool) $client->is_active],
            'folder_id' => $permanent?->id,
            'rubrics' => $rubrics,
            'documents' => $total,
            'last_update' => $last?->toIso8601String(),
        ];
    }

    private function ensureAccess(User $user): void
    {
        if ($user->isPlatformAccount() || $user->roleScope() === 'nominatif') {
            throw new AccessDeniedHttpException('Le module Dossiers permanents n\'est pas disponible pour votre profil.');
        }
    }
}
