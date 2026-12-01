<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\User;
use App\Services\Organisation\ArchiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Archives (maquette : vArchives) : exercices clôturés candidats à l'archivage, dossiers archivés,
 * proposition, retrait, refus, confirmation et réouverture exceptionnelle.
 * Accès : archives.propose, archives.confirm ou archives.reopen, dans son périmètre.
 */
class ArchiveController extends Controller
{
    public function __construct(private readonly ArchiveService $archives) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureAccess($user);

        $base = fn () => Exercise::query()->visibleTo($user)->with(['client:id,code,name', 'cloturePar:id,name', 'archiveProposer:id,name', 'archiver:id,name', 'folder']);

        $candidates = $base()->where('statut', Exercise::STATUT_CLOTURE)->orderBy('annee')->get()
            ->sortBy(fn (Exercise $e) => [$e->client?->name, $e->annee])->values();
        $archived = $base()->where('statut', Exercise::STATUT_ARCHIVE)->orderByDesc('archived_at')->get();

        return response()->json([
            'candidates' => $candidates->map(fn (Exercise $e) => $this->present($e, $user)),
            'archived' => $archived->map(fn (Exercise $e) => $this->present($e, $user)),
            'can' => [
                'propose' => $user->checkPermissionTo(PermissionName::ArchivesPropose->value),
                'confirm' => $user->checkPermissionTo(PermissionName::ArchivesConfirm->value),
                'reopen' => $user->checkPermissionTo(PermissionName::ArchivesReopen->value),
            ],
        ]);
    }

    /**
     * Pastille du menu : propositions qui attendent une confirmation de ce compte (maquette : navBadge).
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isPlatformAccount() || ! $user->checkPermissionTo(PermissionName::ArchivesConfirm->value)) {
            return response()->json(['count' => 0]);
        }

        $count = Exercise::query()->visibleTo($user)
            ->where('statut', Exercise::STATUT_CLOTURE)
            ->whereNotNull('archive_proposed_by')
            ->where('archive_proposed_by', '!=', $user->id)
            ->count();

        return response()->json(['count' => $count]);
    }

    public function propose(Request $request, Exercise $exercise): JsonResponse
    {
        return $this->respond($this->archives->propose($exercise, $request->user()), $request->user(), 'Proposition d\'archivage enregistrée : en attente de confirmation par un autre compte habilité.');
    }

    public function withdraw(Request $request, Exercise $exercise): JsonResponse
    {
        $reason = $this->validateReason($request);

        return $this->respond($this->archives->withdraw($exercise, $request->user(), $reason), $request->user(), 'Proposition d\'archivage retirée.');
    }

    public function refuse(Request $request, Exercise $exercise): JsonResponse
    {
        $reason = $this->validateReason($request);

        return $this->respond($this->archives->refuse($exercise, $request->user(), $reason), $request->user(), 'Proposition d\'archivage refusée.');
    }

    public function confirm(Request $request, Exercise $exercise): JsonResponse
    {
        return $this->respond($this->archives->confirm($exercise, $request->user()), $request->user(), 'Archivage confirmé : l\'exercice est en lecture seule.');
    }

    public function reopen(Request $request, Exercise $exercise): JsonResponse
    {
        $reason = $this->validateReason($request);

        return $this->respond($this->archives->reopen($exercise, $request->user(), $reason), $request->user(), 'Réouverture autorisée : l\'exercice redevient clôturé.');
    }

    private function validateReason(Request $request): string
    {
        return $request->validate(
            ['reason' => ['required', 'string', 'min:'.ArchiveService::REASON_MIN, 'max:500']],
            [
                'reason.required' => 'Le motif est obligatoire.',
                'reason.min' => 'Le motif doit compter au moins '.ArchiveService::REASON_MIN.' caractères.',
            ],
        )['reason'];
    }

    private function respond(Exercise $exercise, User $user, string $message): JsonResponse
    {
        return response()->json([
            'data' => $this->present($exercise->load(['client:id,code,name', 'cloturePar:id,name', 'archiveProposer:id,name', 'archiver:id,name', 'folder']), $user),
            'message' => $message,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Exercise $exercise, User $user): array
    {
        $documents = ArchiveService::documents($exercise);
        $proposal = $exercise->hasArchiveProposal();
        $ownProposal = $proposal && $exercise->archive_proposed_by === $user->id;
        $from = $this->archives->proposableFrom($exercise);
        $delayReached = $from === null || now()->gte($from);

        return [
            'id' => $exercise->id,
            'year' => $exercise->annee,
            'status' => $exercise->statut,
            'client' => $exercise->client ? ['id' => $exercise->client->id, 'code' => $exercise->client->code, 'name' => $exercise->client->name] : null,
            'folder_id' => $exercise->folder_id,
            'documents' => (clone $documents)->count(),
            'unfinished' => (clone $documents)->whereIn('status', ArchiveService::UNFINISHED)->count(),
            'closed_on' => $exercise->date_cloture?->toDateString(),
            'closed_by' => $exercise->cloturePar?->name,
            'proposal' => $proposal ? [
                'by' => $exercise->archiveProposer?->name,
                'at' => $exercise->archive_proposed_at?->toIso8601String(),
                'own' => $ownProposal,
            ] : null,
            // Délai d'archivage des Paramètres : date à partir de laquelle la proposition est possible.
            'proposable_from' => $from?->toDateString(),
            'archived_at' => $exercise->archived_at?->toIso8601String(),
            'archived_by' => $exercise->archiver?->name,
            'can' => [
                'propose' => ! $proposal && $exercise->isCloture() && $delayReached && $user->checkPermissionTo(PermissionName::ArchivesPropose->value),
                'withdraw' => $ownProposal,
                'confirm' => $proposal && ! $ownProposal && $user->checkPermissionTo(PermissionName::ArchivesConfirm->value),
                'reopen' => $exercise->isArchive() && $user->checkPermissionTo(PermissionName::ArchivesReopen->value),
            ],
        ];
    }

    private function ensureAccess(User $user): void
    {
        $allowed = ! $user->isPlatformAccount() && collect([PermissionName::ArchivesPropose, PermissionName::ArchivesConfirm, PermissionName::ArchivesReopen])
            ->contains(fn (PermissionName $p) => $user->checkPermissionTo($p->value));

        if (! $allowed) {
            throw new AccessDeniedHttpException('Le module Archives n\'est pas disponible pour votre profil.');
        }
    }
}
