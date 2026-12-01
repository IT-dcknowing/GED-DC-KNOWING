<?php

namespace App\Console\Commands;

use App\Enums\PermissionName;
use App\Models\Company;
use App\Models\Document;
use App\Models\Exercise;
use App\Models\User;
use App\Services\Organisation\CompanySettingsService;
use App\Services\Organisation\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * Synthèse hebdomadaire (Paramètres : notify.digest, décision N3) : chaque lundi à 7 h, une
 * notification par compte concerné (documents à valider, dépôts rejetés à corriger, propositions
 * d'archivage à confirmer). Aucun envoi pour un compte sans élément ni pour une compagnie qui
 * n'a pas activé la synthèse.
 */
class WeeklyDigest extends Command
{
    protected $signature = 'ged:weekly-digest';

    protected $description = 'Produit la synthèse hebdomadaire des éléments à traiter';

    public function handle(CompanySettingsService $settings, NotificationService $notifications): int
    {
        $sent = 0;

        foreach (Company::query()->where('is_active', true)->get() as $company) {
            if (! $settings->get('notify.digest', $company->id)) {
                continue;
            }

            foreach (User::query()->where('company_id', $company->id)->where('is_active', true)->get() as $user) {
                // Le périmètre (scopes de compagnie et de visibilité) se calcule au nom du compte.
                Auth::setUser($user);
                $parts = $this->parts($user);

                if ($parts !== []) {
                    $notifications->digest($user, 'Synthèse de la semaine : '.implode(', ', $parts).'.');
                    $sent++;
                }
            }
        }

        Auth::forgetUser();
        $this->components->info("Synthèse hebdomadaire : {$sent} notification(s).");

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function parts(User $user): array
    {
        $parts = [];
        $toValidate = Document::query()->validatableBy($user)
            ->whereIn('status', [Document::STATUS_PENDING, Document::STATUS_REVIEW])
            ->where('depositor_id', '!=', $user->id)->count();
        $rejected = Document::query()->visibleTo($user)->where('depositor_id', $user->id)->where('status', Document::STATUS_REJECTED)->count();
        $archives = $user->checkPermissionTo(PermissionName::ArchivesConfirm->value)
            ? Exercise::query()->visibleTo($user)->where('statut', Exercise::STATUT_CLOTURE)->whereNotNull('archive_proposed_by')->where('archive_proposed_by', '!=', $user->id)->count()
            : 0;

        if ($toValidate > 0) {
            $parts[] = $toValidate.' document(s) à valider';
        }
        if ($rejected > 0) {
            $parts[] = $rejected.' dépôt(s) rejeté(s) à corriger';
        }
        if ($archives > 0) {
            $parts[] = $archives.' proposition(s) d\'archivage à confirmer';
        }

        return $parts;
    }
}
