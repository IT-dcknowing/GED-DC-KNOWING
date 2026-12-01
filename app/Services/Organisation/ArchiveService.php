<?php

namespace App\Services\Organisation;

use App\Enums\AuditEvent;
use App\Enums\PermissionName;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\Folder;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Archivage contrôlé des exercices (maquette : vArchives, RG-11, RG-12, décisions A1 à A4).
 *
 * - L'archivage n'est jamais automatique : proposition (archives.propose) puis confirmation
 *   (archives.confirm) par un AUTRE compte (A1). Possible dès la clôture (A4).
 * - Proposition refusée tant que l'exercice contient des documents non finalisés (A2).
 * - Une proposition se retire (son auteur) ou se refuse (un compte qui confirme), avec motif (A3).
 * - Après confirmation : lecture seule (déjà posée par la clôture). Réouverture exceptionnelle
 *   motivée (archives.reopen) : l'exercice redevient clôturé.
 */
class ArchiveService
{
    public const REASON_MIN = 10;

    /** Statuts de documents qui empêchent l'archivage. */
    public const UNFINISHED = [Document::STATUS_DRAFT, Document::STATUS_PENDING, Document::STATUS_REVIEW, Document::STATUS_REJECTED];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanySettingsService $settings,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Date à partir de laquelle l'exercice peut être proposé (Paramètres d'archivage, S4) : délai
     * compté depuis la fin de l'exercice (31/12) ; null sans délai (dès la clôture, A4).
     */
    public function proposableFrom(Exercise $exercise): ?\Illuminate\Support\Carbon
    {
        $years = (int) $this->settings->get('archive.delay_years', (int) $exercise->company_id);

        return $years > 0 ? \Illuminate\Support\Carbon::create((int) $exercise->annee + $years + 1, 1, 1)->startOfDay() : null;
    }

    /**
     * Documents (hors corbeille) rangés dans le dossier de l'exercice et ses sous-dossiers.
     *
     * @return Builder<Document>
     */
    public static function documents(Exercise $exercise): Builder
    {
        $folder = $exercise->folder;

        if ($folder === null) {
            return Document::query()->whereRaw('1 = 0');
        }

        return Document::query()->whereIn('folder_id', Folder::query()
            ->where('client_id', $exercise->client_id)
            ->withinPath($folder->path)
            ->select('id'));
    }

    public function propose(Exercise $exercise, User $actor): Exercise
    {
        $this->authorize($actor, PermissionName::ArchivesPropose, $exercise);

        $result = $this->locked($exercise, function (Exercise $exercise) use ($actor) {
            if (! $exercise->isCloture()) {
                throw ValidationException::withMessages(['exercise' => 'Seul un exercice clôturé peut être proposé à l\'archivage.']);
            }

            if ($exercise->hasArchiveProposal()) {
                throw ValidationException::withMessages(['exercise' => 'Une proposition d\'archivage attend déjà sa confirmation.']);
            }

            $from = $this->proposableFrom($exercise);

            if ($from !== null && now()->lt($from)) {
                throw ValidationException::withMessages(['exercise' => 'Délai d\'archivage non atteint : cet exercice pourra être proposé à partir du '.$from->format('d/m/Y').' (Paramètres d\'archivage).']);
            }

            $unfinished = self::documents($exercise)->whereIn('status', self::UNFINISHED)->count();

            if ($unfinished > 0) {
                throw ValidationException::withMessages(['exercise' => $unfinished.' document(s) de cet exercice ne sont pas finalisés (brouillon, en attente, en vérification ou rejeté) : traitez-les avant de proposer l\'archivage.']);
            }

            $exercise->forceFill(['archive_proposed_by' => $actor->id, 'archive_proposed_at' => now()])->save();
            $this->log(AuditEvent::ArchiveProposed, $exercise, $actor, ['documents' => self::documents($exercise)->count()]);

            return $exercise;
        });

        $this->notifications->archiveProposed($result, $actor);

        return $result;
    }

    public function withdraw(Exercise $exercise, User $actor, string $reason): Exercise
    {
        $this->authorize($actor, PermissionName::ArchivesPropose, $exercise);

        return $this->locked($exercise, function (Exercise $exercise) use ($actor, $reason) {
            $this->expectProposal($exercise);

            if ($exercise->archive_proposed_by !== $actor->id) {
                throw new AccessDeniedHttpException('Seul l\'auteur de la proposition peut la retirer.');
            }

            return $this->clearProposal($exercise, $actor, AuditEvent::ArchiveWithdrawn, $this->reason($reason));
        });
    }

    public function refuse(Exercise $exercise, User $actor, string $reason): Exercise
    {
        $this->authorize($actor, PermissionName::ArchivesConfirm, $exercise);

        $proposer = Exercise::query()->whereKey($exercise->id)->value('archive_proposed_by');
        $result = $this->locked($exercise, function (Exercise $exercise) use ($actor, $reason) {
            $this->expectProposal($exercise);
            $this->expectOtherAccount($exercise, $actor, 'refuser');

            return $this->clearProposal($exercise, $actor, AuditEvent::ArchiveRefused, $this->reason($reason));
        });

        $this->notifications->archiveDecided($result, $proposer, $actor, 'refusée', trim($reason));

        return $result;
    }

    public function confirm(Exercise $exercise, User $actor): Exercise
    {
        $this->authorize($actor, PermissionName::ArchivesConfirm, $exercise);

        $proposer = Exercise::query()->whereKey($exercise->id)->value('archive_proposed_by');
        $result = $this->locked($exercise, function (Exercise $exercise) use ($actor) {
            $this->expectProposal($exercise);
            $this->expectOtherAccount($exercise, $actor, 'confirmer');

            $proposer = $exercise->archive_proposed_by;
            $exercise->forceFill([
                'statut' => Exercise::STATUT_ARCHIVE,
                'archived_by' => $actor->id,
                'archived_at' => now(),
            ])->save();

            // Lecture seule : déjà posée par la clôture, réaffirmée pour tout dossier ajouté depuis.
            $folder = $exercise->folder;
            if ($folder !== null) {
                Folder::query()->where('client_id', $exercise->client_id)->withinPath($folder->path)->update(['is_read_only' => true]);
            }

            $this->log(AuditEvent::ArchiveConfirmed, $exercise, $actor, [
                'proposed_by' => User::query()->find($proposer)?->name,
                'documents' => self::documents($exercise)->count(),
            ]);

            return $exercise;
        });

        $this->notifications->archiveDecided($result, $proposer, $actor, 'confirmée');

        return $result;
    }

    public function reopen(Exercise $exercise, User $actor, string $reason): Exercise
    {
        $this->authorize($actor, PermissionName::ArchivesReopen, $exercise);
        $reason = $this->reason($reason);

        $result = $this->locked($exercise, function (Exercise $exercise) use ($actor, $reason) {
            if (! $exercise->isArchive()) {
                throw ValidationException::withMessages(['exercise' => 'Seul un exercice archivé peut faire l\'objet d\'une réouverture exceptionnelle.']);
            }

            $exercise->forceFill([
                'statut' => Exercise::STATUT_CLOTURE,
                'archive_proposed_by' => null,
                'archive_proposed_at' => null,
                'archived_by' => null,
                'archived_at' => null,
                'reopened_at' => now(),
                'reopened_by' => $actor->id,
                'reopen_reason' => $reason,
            ])->save();

            $this->log(AuditEvent::ArchiveReopened, $exercise, $actor, ['reason' => $reason]);

            return $exercise;
        });

        $this->notifications->archiveReopened($result, $actor, $reason);

        return $result;
    }

    private function authorize(User $actor, PermissionName $permission, Exercise $exercise): void
    {
        if ($actor->isPlatformAccount() || ! $actor->checkPermissionTo($permission->value)
            || ! Exercise::query()->visibleTo($actor)->whereKey($exercise->id)->exists()) {
            throw new AccessDeniedHttpException('Action d\'archivage non autorisée pour votre profil.');
        }
    }

    private function expectProposal(Exercise $exercise): void
    {
        if (! $exercise->hasArchiveProposal()) {
            throw ValidationException::withMessages(['exercise' => 'Aucune proposition d\'archivage n\'est en attente pour cet exercice.']);
        }
    }

    private function expectOtherAccount(Exercise $exercise, User $actor, string $verb): void
    {
        if ($exercise->archive_proposed_by === $actor->id) {
            throw new AccessDeniedHttpException('Double contrôle : vous ne pouvez pas '.$verb.' votre propre proposition.');
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::REASON_MIN) {
            throw ValidationException::withMessages(['reason' => 'Le motif doit compter au moins '.self::REASON_MIN.' caractères.']);
        }

        return mb_substr($reason, 0, 500);
    }

    private function clearProposal(Exercise $exercise, User $actor, AuditEvent $event, string $reason): Exercise
    {
        $proposer = User::query()->find($exercise->archive_proposed_by)?->name;
        $exercise->forceFill(['archive_proposed_by' => null, 'archive_proposed_at' => null])->save();
        $this->log($event, $exercise, $actor, ['reason' => $reason, 'proposed_by' => $proposer]);

        return $exercise;
    }

    /**
     * @param  callable(Exercise): Exercise  $callback
     */
    private function locked(Exercise $exercise, callable $callback): Exercise
    {
        return DB::transaction(fn () => $callback(Exercise::query()->lockForUpdate()->findOrFail($exercise->id)));
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(AuditEvent $event, Exercise $exercise, User $actor, array $details = []): void
    {
        $this->audit->log($event, true, details: ['exercise' => $exercise->load('client')->auditReference()] + array_filter($details, fn ($v) => $v !== null), actor: $actor);
    }
}
