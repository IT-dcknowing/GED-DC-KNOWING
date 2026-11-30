<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organisation\ReopenExerciseRequest;
use App\Http\Requests\Organisation\StoreExerciseRequest;
use App\Http\Resources\ExerciseResource;
use App\Models\Client;
use App\Models\Exercise;
use App\Models\User;
use App\Services\Organisation\ExerciseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Module Exercices annuels (lot 2.3, CDC section 3, RG-06, maquette vExercises).
 */
class ExerciseController extends Controller
{
    private const RELATIONS = ['client:id,code,name,company_id', 'folder:id,path,is_read_only', 'creator:id,name', 'cloturePar:id,name', 'reopenedBy:id,name'];

    public function __construct(private readonly ExerciseService $exercises) {}

    /**
     * Exercices de tous les clients visibles, triés par code client puis année décroissante.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Exercise::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', Rule::in([Exercise::STATUT_ACTIF, Exercise::STATUT_CLOTURE, Exercise::STATUT_ARCHIVE])],
            'annee' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $user = $request->user();

        $exercises = Exercise::query()
            ->visibleTo($user)
            ->with(self::RELATIONS)
            ->when($filters['search'] ?? null, function ($query, $search) {
                // « % » et « _ » saisis sont cherchés tels quels.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                $query->whereHas('client', fn ($q) => $q
                    ->whereRaw("name like ? escape '!'", [$pattern])
                    ->orWhereRaw("code like ? escape '!'", [$pattern]));
            })
            ->when($filters['statut'] ?? null, fn ($query, $statut) => $query->where('statut', $statut))
            ->when($filters['annee'] ?? null, fn ($query, $annee) => $query->where('annee', $annee))
            ->orderBy(Client::select('code')->whereColumn('clients.id', 'exercises.client_id'))
            ->orderByDesc('annee')
            ->paginate(25)
            ->withQueryString();

        return ExerciseResource::collection($exercises)->additional([
            'years' => Exercise::query()->visibleTo($user)->distinct()->orderByDesc('annee')->pluck('annee'),
            'creatable_clients' => $this->creatableClients($user),
        ]);
    }

    /**
     * Exercices d'un client (fiche client).
     */
    public function forClient(Client $client): AnonymousResourceCollection
    {
        Gate::authorize('view', $client);

        return ExerciseResource::collection(
            $client->exercises()->with(self::RELATIONS)->orderByDesc('annee')->get(),
        );
    }

    public function show(Exercise $exercise): ExerciseResource
    {
        Gate::authorize('view', $exercise);

        return new ExerciseResource($exercise->load(self::RELATIONS));
    }

    /**
     * Création manuelle : année en cours ou passée (Q-10).
     */
    public function store(StoreExerciseRequest $request, Client $client): JsonResponse
    {
        Gate::authorize('create', [Exercise::class, $client]);

        if (! $client->is_active) {
            throw ValidationException::withMessages([
                'client' => 'Ce client est radié : aucun nouvel exercice ne peut lui être ouvert.',
            ]);
        }

        $exercise = $this->exercises->create($client, (int) $request->validated('annee'), $request->user());

        return (new ExerciseResource($exercise->load(self::RELATIONS)))
            ->additional(['message' => 'Exercice créé. Son dossier et ses 7 rubriques ont été générés sous B_EXERCICES.'])
            ->response()
            ->setStatusCode(201);
    }

    public function close(Request $request, Exercise $exercise): ExerciseResource
    {
        Gate::authorize('close', $exercise);

        return (new ExerciseResource($this->exercises->close($exercise, $request->user())->load(self::RELATIONS)))
            ->additional(['message' => 'Exercice clôturé. Son dossier est désormais en lecture seule.']);
    }

    public function reopen(ReopenExerciseRequest $request, Exercise $exercise): ExerciseResource
    {
        Gate::authorize('reopen', $exercise);

        $exercise = $this->exercises->reopen($exercise, $request->validated('reason'), $request->user());

        return (new ExerciseResource($exercise->load(self::RELATIONS)))
            ->additional(['message' => 'Exercice rouvert. Son dossier est de nouveau modifiable.']);
    }

    /**
     * Clients pour lesquels le compte peut créer un exercice (formulaire de création).
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, code: string, name: string}>
     */
    private function creatableClients(User $user): \Illuminate\Support\Collection
    {
        if (! $user->hasPermissionTo(PermissionName::ExercisesCreate->value)) {
            return collect();
        }

        return Client::query()
            ->where('is_active', true)
            ->when(
                $user->hasDepartmentScope(),
                fn ($query) => $query->whereHas('departments', fn ($q) => $q->whereKey($user->department_id ?? 0)),
                fn ($query) => $query->visibleTo($user),
            )
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (Client $client) => ['id' => $client->id, 'code' => $client->code, 'name' => $client->name]);
    }
}
