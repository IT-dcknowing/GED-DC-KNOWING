<?php

namespace App\Services\Organisation;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Notifications internes (maquette : cloche de l'en-tête, décisions N1 à N3 du 30/11/2026).
 *
 * Chaque famille obéit à son interrupteur des Paramètres (notify.*). Une notification ne fait
 * jamais échouer l'action qui la déclenche, et l'auteur de l'action n'est jamais notifié.
 *
 * - N1 dépôt soumis : Responsables des départements qui suivent le client (Directeur pour un client
 *   sans département) ; Espace Cabinet : Directeur.
 * - Validation, rejet : le déposant.
 * - N2 archivage : proposition aux comptes qui confirment ; confirmation, refus, retrait à l'auteur
 *   de la proposition ; réouverture au Directeur et au Responsable GED.
 * - N3 synthèse hebdomadaire : commande ged:weekly-digest (lundi 7 h).
 */
class NotificationService
{
    public function __construct(private readonly CompanySettingsService $settings) {}

    public function documentSubmitted(Document $document, User $actor): void
    {
        $this->safely(function () use ($document, $actor) {
            $serviceId = $document->space === 'cabinet' ? $document->folder?->department_id : null;
            $recipients = $serviceId !== null
                // Entreprise (02/12/2026) : le responsable du service du dossier.
                ? $this->companyUsers((int) $document->company_id)->role(RoleName::DepartmentManager->value)->where('department_id', $serviceId)->get()
                : ($document->space === 'cabinet' || ($document->client !== null && ! $document->client->departments()->exists())
                ? $this->companyUsers((int) $document->company_id)->role(RoleName::Director->value)->get()
                : $this->companyUsers((int) $document->company_id)->role(RoleName::DepartmentManager->value)
                    ->whereIn('department_id', $document->client?->departments()->pluck('departments.id') ?? collect())
                    ->get());

            $this->send($recipients, $actor, 'notify.deposit', 'document.submitted', 'stamp',
                'Document à valider : « '.$document->label.' » ('.($document->client?->name ?? 'Espace Cabinet').'), déposé par '.$actor->name.'.',
                '/validations');
        });
    }

    public function documentDecided(Document $document, User $actor, bool $approved): void
    {
        $this->safely(function () use ($document, $actor, $approved) {
            $text = $approved
                ? 'Votre document « '.$document->label.' » a été validé par '.$actor->name.'.'
                : 'Votre document « '.$document->label.' » a été rejeté par '.$actor->name.' : '.$document->reject_reason;

            $this->send(User::query()->whereKey($document->depositor_id)->get(), $actor,
                $approved ? 'notify.validation' : 'notify.rejection',
                $approved ? 'document.approved' : 'document.rejected',
                $approved ? 'circle-check' : 'circle-x', $text, '/validations');
        });
    }

    public function archiveProposed(Exercise $exercise, User $actor): void
    {
        $this->safely(function () use ($exercise, $actor) {
            $recipients = $this->companyUsers((int) $exercise->company_id)->get()->filter(fn (User $u) => $u->checkPermissionTo(PermissionName::ArchivesConfirm->value))
                ->filter(fn (User $u) => Exercise::query()->visibleTo($u)->whereKey($exercise->id)->exists());

            $this->send($recipients, $actor, 'notify.archive', 'archive.proposed', 'archive',
                'Proposition d\'archivage : exercice '.$exercise->annee.' de '.$exercise->client?->name.', par '.$actor->name.', attend une confirmation.',
                '/archives');
        });
    }

    /**
     * Confirmation, refus ou retrait : l'auteur de la proposition est prévenu.
     */
    public function archiveDecided(Exercise $exercise, ?int $proposerId, User $actor, string $outcome, ?string $reason = null): void
    {
        $this->safely(function () use ($exercise, $proposerId, $actor, $outcome, $reason) {
            $text = 'Votre proposition d\'archivage de l\'exercice '.$exercise->annee.' ('.$exercise->client?->name.') a été '.$outcome.' par '.$actor->name
                .($reason ? ' : '.$reason : '.');

            $this->send(User::query()->whereKey($proposerId)->get(), $actor, 'notify.archive', 'archive.decided',
                $outcome === 'confirmée' ? 'circle-check' : 'circle-x', $text, '/archives');
        });
    }

    public function archiveReopened(Exercise $exercise, User $actor, string $reason): void
    {
        $this->safely(function () use ($exercise, $actor, $reason) {
            $recipients = $this->companyUsers((int) $exercise->company_id)->role([RoleName::Director->value, RoleName::GedManager->value])->get();

            $this->send($recipients, $actor, 'notify.archive', 'archive.reopened', 'lock-open',
                'Réouverture exceptionnelle de l\'exercice '.$exercise->annee.' ('.$exercise->client?->name.') par '.$actor->name.' : '.$reason,
                '/archives');
        });
    }

    /**
     * Quota de stockage (décision B4) : alerte d'exploitation aux Responsables GED et aux
     * Administrateurs de compagnie (settings.documentary), auteur du dépôt compris, sans interrupteur.
     */
    public function storageAlert(int $companyId, User $actor, int $percent, string $used, string $quota): void
    {
        $this->safely(function () use ($companyId, $percent, $used, $quota) {
            $recipients = $this->companyUsers($companyId)->get()->filter(fn (User $u) => $u->checkPermissionTo(PermissionName::SettingsDocumentary->value));

            foreach ($recipients as $user) {
                UserNotification::create([
                    'company_id' => $companyId,
                    'user_id' => $user->id,
                    'kind' => 'storage.alert',
                    'icon' => 'hard-drive',
                    'text' => 'Espace de stockage utilisé à '.$percent.' % ('.$used.' sur '.$quota.'). Au-delà du quota, les dépôts seront refusés.',
                    'link' => '/parametres',
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Virus détecté lors d'une analyse différée (décision T1) : Responsables GED et Administrateurs
     * de compagnie (settings.documentary), sans interrupteur.
     */
    public function virusDetected(Document $document, string $signature): void
    {
        $this->safely(function () use ($document, $signature) {
            $recipients = $this->companyUsers((int) $document->company_id)->get()->filter(fn (User $u) => $u->checkPermissionTo(PermissionName::SettingsDocumentary->value));

            foreach ($recipients as $user) {
                UserNotification::create([
                    'company_id' => $document->company_id,
                    'user_id' => $user->id,
                    'kind' => 'document.virus',
                    'icon' => 'shield-alert',
                    'text' => 'Virus détecté (« '.$signature.' ») dans « '.$document->stored_name.' » : le fichier est bloqué.',
                    'link' => '/journal',
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Notification directe (synthèse hebdomadaire), sans auteur.
     */
    public function digest(User $user, string $text): void
    {
        UserNotification::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'kind' => 'digest',
            'icon' => 'calendar',
            'text' => mb_substr($text, 0, 300),
            'link' => '/',
            'created_at' => now(),
        ]);
    }

    /**
     * @return Builder<User>
     */
    private function companyUsers(int $companyId)
    {
        return User::query()->where('company_id', $companyId)->where('is_active', true);
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    private function send(Collection $recipients, User $actor, string $setting, string $kind, string $icon, string $text, ?string $link): void
    {
        if (! $this->settings->get($setting, (int) $actor->company_id)) {
            return;
        }

        foreach ($recipients->unique('id') as $user) {
            if ($user->id === $actor->id || ! $user->is_active) {
                continue;
            }

            UserNotification::create([
                'company_id' => $user->company_id,
                'user_id' => $user->id,
                'kind' => $kind,
                'icon' => $icon,
                'text' => mb_substr($text, 0, 300),
                'link' => $link,
                'created_at' => now(),
            ]);
        }
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            // Une notification ne doit jamais faire échouer l'action métier.
            report($e);
        }
    }
}
