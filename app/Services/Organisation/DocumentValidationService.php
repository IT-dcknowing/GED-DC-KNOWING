<?php

namespace App\Services\Organisation;

use App\Enums\AuditEvent;
use App\Models\Document;
use App\Models\DocumentDecision;
use App\Models\DocumentType;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Circuit de validation (maquette : vValidations, décisions du 30/11/2026).
 *
 * Brouillon -> En attente -> En cours de vérification -> Validé ou Rejeté (motif obligatoire,
 * RG-10). Seuls les types qui demandent une validation y entrent (X3). Personne ne valide son
 * propre dépôt. Une nouvelle version d'un document du circuit repasse En attente (RG-09).
 */
class DocumentValidationService
{
    public const REASON_MIN = 10;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Statut d'un nouveau dépôt : « Déposé » sans validation, sinon brouillon ou en attente.
     */
    public static function initialStatus(DocumentType $type, bool $submit): string
    {
        if (! $type->requires_validation) {
            return Document::STATUS_DEPOSITED;
        }

        return $submit ? Document::STATUS_PENDING : Document::STATUS_DRAFT;
    }

    /** Vrai si le compte a déposé le document ou sa version courante. */
    public static function isOwnDeposit(Document $document, User $user): bool
    {
        return $document->depositor_id === $user->id || $document->currentVersion?->uploader_id === $user->id;
    }

    public function submit(Document $document, User $actor): Document
    {
        $this->expectStatus($document, [Document::STATUS_DRAFT], 'Seul un brouillon peut être soumis à validation.');

        return $this->transition($document, $actor, DocumentDecision::SUBMITTED, AuditEvent::DocumentSubmitted, [
            'status' => Document::STATUS_PENDING,
            'submitted_at' => now(),
        ]);
    }

    public function takeInCharge(Document $document, User $actor): Document
    {
        $this->expectStatus($document, [Document::STATUS_PENDING], 'Seul un document en attente peut être pris en charge.');

        return $this->transition($document, $actor, DocumentDecision::TAKEN, AuditEvent::DocumentTakenInCharge, [
            'status' => Document::STATUS_REVIEW,
            'validator_id' => $actor->id,
        ]);
    }

    public function approve(Document $document, User $actor): Document
    {
        $this->expectStatus($document, [Document::STATUS_PENDING, Document::STATUS_REVIEW], 'Ce document n\'est pas en attente de validation.');

        return $this->transition($document, $actor, DocumentDecision::APPROVED, AuditEvent::DocumentApproved, [
            'status' => Document::STATUS_APPROVED,
            'validator_id' => $actor->id,
            'decided_at' => now(),
            'reject_reason' => null,
        ]);
    }

    public function reject(Document $document, User $actor, string $reason): Document
    {
        $this->expectStatus($document, [Document::STATUS_PENDING, Document::STATUS_REVIEW], 'Ce document n\'est pas en attente de validation.');
        $reason = trim($reason);

        if (mb_strlen($reason) < self::REASON_MIN) {
            throw ValidationException::withMessages(['reason' => 'Le motif du rejet doit compter au moins '.self::REASON_MIN.' caractères.']);
        }

        return $this->transition($document, $actor, DocumentDecision::REJECTED, AuditEvent::DocumentRejected, [
            'status' => Document::STATUS_REJECTED,
            'validator_id' => $actor->id,
            'decided_at' => now(),
            'reject_reason' => mb_substr($reason, 0, 500),
        ], $reason);
    }

    /**
     * Après une nouvelle version : un document du circuit (hors brouillon) repasse En attente,
     * la décision précédente reste dans l'historique.
     */
    public function resubmitAfterNewVersion(Document $document, User $actor): void
    {
        if (! $document->inWorkflow() || $document->status === Document::STATUS_DRAFT) {
            return;
        }

        $document->forceFill([
            'status' => Document::STATUS_PENDING,
            'validator_id' => null,
            'submitted_at' => now(),
            'decided_at' => null,
            'reject_reason' => null,
        ])->save();

        $this->record($document, $actor, DocumentDecision::SUBMITTED, null);
        $this->notifications->documentSubmitted($document, $actor);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function expectStatus(Document $document, array $allowed, string $message): void
    {
        if (! in_array($document->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function transition(Document $document, User $actor, string $action, AuditEvent $event, array $changes, ?string $reason = null): Document
    {
        $result = DB::transaction(function () use ($document, $actor, $action, $event, $changes, $reason) {
            $locked = Document::query()->lockForUpdate()->findOrFail($document->id);
            $from = $locked->status;

            // Le statut a pu changer entre l'affichage et l'action (autre valideur).
            if ($from !== $document->status) {
                throw ValidationException::withMessages(['status' => 'Le statut du document a changé entre-temps : actualisez la page.']);
            }

            $locked->forceFill($changes)->save();
            $this->record($locked, $actor, $action, $reason);

            $this->audit->log($event, true, details: array_filter([
                'document' => $locked->auditReference(),
                'from' => Document::STATUS_LABELS[$from] ?? $from,
                'to' => Document::STATUS_LABELS[$locked->status] ?? $locked->status,
                'version' => $locked->versions_count,
                'reason' => $reason,
            ], fn ($v) => $v !== null), actor: $actor);

            return $locked;
        });

        // Notifications (N1) : soumission aux valideurs, décision au déposant.
        match ($action) {
            DocumentDecision::SUBMITTED => $this->notifications->documentSubmitted($result, $actor),
            DocumentDecision::APPROVED => $this->notifications->documentDecided($result, $actor, true),
            DocumentDecision::REJECTED => $this->notifications->documentDecided($result, $actor, false),
            default => null,
        };

        return $result;
    }

    private function record(Document $document, User $actor, string $action, ?string $reason): void
    {
        DocumentDecision::create([
            'company_id' => $document->company_id,
            'document_id' => $document->id,
            'user_id' => $actor->id,
            'action' => $action,
            'reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
            'version_number' => $document->versions_count,
            'created_at' => now(),
        ]);
    }
}
