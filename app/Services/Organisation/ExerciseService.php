<?php

namespace App\Services\Organisation;

use App\Enums\AuditEvent;
use App\Enums\FolderKind;
use App\Models\Client;
use App\Models\Exercise;
use App\Models\Folder;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exercices annuels (lot 2.3, CDC section 3, RG-06, décisions du 27/11/2026).
 *
 * - Q-10 : un exercice couvre toujours l'année civile. Il est créé automatiquement
 *   à la création d'un client (année en cours) et chaque 1er janvier (commande
 *   ged:exercises-open) ; les années passées sont créées à la main.
 * - MAN-05 / CDC-06 : clôture manuelle à partir du 1er janvier N+1. Le dossier de
 *   l'année, ses 7 rubriques et leurs sous-dossiers passent en lecture seule.
 * - Réouverture motivée : le dossier redevient modifiable.
 * Chaque création, clôture et réouverture est journalisée (E3).
 */
class ExerciseService
{
    /** Les 6 rubriques d'un exercice (décision X1 du 29/11/2026), dans l'ordre de la maquette. */
    public const RUBRIQUES = [
        'Pièces comptables',
        'Fiscal',
        'Social',
        'Travaux cabinet',
        'États financiers',
        'Échanges',
    ];

    public function __construct(
        private readonly FolderService $folders,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Création manuelle d'un exercice (année en cours ou passée).
     *
     * @throws ValidationException si l'exercice existe déjà
     */
    public function create(Client $client, int $annee, User $actor): Exercise
    {
        $exercise = $this->open($client, $annee, $actor, automatic: false);

        if ($exercise === null) {
            throw ValidationException::withMessages([
                'annee' => "Un exercice existe déjà pour ce client sur l'année {$annee}.",
            ]);
        }

        return $exercise;
    }

    /**
     * Ouvre l'exercice d'une année s'il n'existe pas encore. Rejouable sans doublon :
     * renvoie null quand l'exercice existe déjà. Utilisé à la création d'un client
     * et par la commande ged:exercises-open.
     */
    public function open(Client $client, int $annee, ?User $actor, bool $automatic = true): ?Exercise
    {
        return DB::transaction(function () use ($client, $annee, $actor, $automatic) {
            // Verrou sur le client : deux ouvertures simultanées ne créent pas deux exercices.
            $client = Client::query()->lockForUpdate()->findOrFail($client->id);

            if (Exercise::query()->where('client_id', $client->id)->where('annee', $annee)->exists()) {
                return null;
            }

            $exercise = Exercise::create([
                'company_id' => $client->company_id,
                'client_id' => $client->id,
                'annee' => $annee,
                'statut' => Exercise::STATUT_ACTIF,
                'created_by' => $actor?->id,
            ]);

            $folder = $this->createExerciseFolder($client, $exercise);
            $exercise->forceFill(['folder_id' => $folder->id])->save();
            $exercise->setRelation('client', $client);

            $this->audit->log(AuditEvent::ExerciseCreated, true, details: [
                'exercise' => $exercise->auditReference(),
                'folder' => $folder->path,
                'mode' => $automatic ? 'automatique' : 'manuel',
            ], actor: $actor);

            return $exercise;
        });
    }

    /**
     * Clôture : possible à partir du 1er janvier N+1, sur un exercice actif.
     */
    public function close(Exercise $exercise, User $actor): Exercise
    {
        return DB::transaction(function () use ($exercise, $actor) {
            $exercise = Exercise::query()->lockForUpdate()->findOrFail($exercise->id);

            if (! $exercise->isActif()) {
                throw ValidationException::withMessages([
                    'exercise' => 'Seul un exercice actif peut être clôturé.',
                ]);
            }

            if ($exercise->annee >= (int) now()->year) {
                throw ValidationException::withMessages([
                    'exercise' => 'L\'exercice '.$exercise->annee.' ne peut être clôturé qu\'à partir du 1er janvier '.($exercise->annee + 1).'.',
                ]);
            }

            $exercise->forceFill([
                'statut' => Exercise::STATUT_CLOTURE,
                'date_cloture' => now()->toDateString(),
                'cloture_par' => $actor->id,
            ])->save();

            $folders = $this->setReadOnly($exercise, true);

            $this->audit->log(AuditEvent::ExerciseClosed, true, details: [
                'exercise' => $exercise->load('client')->auditReference(),
                'read_only_folders' => $folders,
            ], actor: $actor);

            return $exercise;
        });
    }

    /**
     * Réouverture motivée d'un exercice clôturé. Un exercice archivé relève du lot 5.1.
     */
    public function reopen(Exercise $exercise, string $reason, User $actor): Exercise
    {
        return DB::transaction(function () use ($exercise, $reason, $actor) {
            $exercise = Exercise::query()->lockForUpdate()->findOrFail($exercise->id);

            if (! $exercise->isCloture()) {
                throw ValidationException::withMessages([
                    'exercise' => 'Seul un exercice clôturé peut être rouvert.',
                ]);
            }

            $previousClosing = $exercise->date_cloture?->toDateString();

            $exercise->forceFill([
                'statut' => Exercise::STATUT_ACTIF,
                'date_cloture' => null,
                'cloture_par' => null,
                'reopened_at' => now(),
                'reopened_by' => $actor->id,
                'reopen_reason' => $reason,
            ])->save();

            $folders = $this->setReadOnly($exercise, false);

            $this->audit->log(AuditEvent::ExerciseReopened, true, details: [
                'exercise' => $exercise->load('client')->auditReference(),
                'reason' => $reason,
                'previous_closing' => $previousClosing,
                'folders' => $folders,
            ], actor: $actor);

            return $exercise;
        });
    }

    /**
     * Passe le dossier de l'année et tous ses descendants en lecture seule, ou les rend modifiables.
     *
     * @return int nombre de dossiers modifiés
     */
    private function setReadOnly(Exercise $exercise, bool $readOnly): int
    {
        $folder = $exercise->folder;

        if ($folder === null) {
            return 0;
        }

        return Folder::query()
            ->where('client_id', $exercise->client_id)
            ->withinPath($folder->path)
            ->update(['is_read_only' => $readOnly]);
    }

    /**
     * Crée le dossier EX_AAAA du client et ses rubriques (décision X1) ; réutilisé s'il existe déjà.
     */
    private function createExerciseFolder(Client $client, Exercise $exercise): Folder
    {
        return $this->folders->createExerciseFolder($client, (int) $exercise->annee, $exercise->created_by);
    }
}
