<?php

namespace App\Services\Organisation;

use App\Enums\AuditEvent;
use App\Enums\PermissionName;
use App\Models\User;
use App\Services\Security\AuditLogger;
use App\Support\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Réglages d'une compagnie (maquette : vSettings, décisions S1 à S4 du 30/11/2026).
 *
 * - Dépôt (settings.documentary) : taille maximale par fichier (plafond Q-04 : 500 Mo), dépôt multiple.
 * - Archivage (settings.documentary) : délai avant proposition, compté depuis la fin de l'exercice.
 * - Notifications (settings.manage) : enregistrées dès maintenant, appliquées par le module Notifications.
 */
class CompanySettingsService
{
    /** Clé => [valeur par défaut, valeurs admises (null : booléen), permission requise]. */
    public const DEFINITIONS = [
        'deposit.max_mb' => [500, [25, 50, 100, 200, 500], PermissionName::SettingsDocumentary],
        'deposit.multiple' => [true, null, PermissionName::SettingsDocumentary],
        'archive.delay_years' => [0, [0, 1, 5, 7, 10], PermissionName::SettingsDocumentary],
        'notify.deposit' => [true, null, PermissionName::SettingsManage],
        'notify.validation' => [true, null, PermissionName::SettingsManage],
        'notify.rejection' => [true, null, PermissionName::SettingsManage],
        'notify.archive' => [true, null, PermissionName::SettingsManage],
        'notify.digest' => [false, null, PermissionName::SettingsManage],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Réglages d'une compagnie (valeurs enregistrées, sinon valeurs par défaut).
     *
     * @return array<string, mixed>
     */
    public function all(?int $companyId = null): array
    {
        $companyId ??= CurrentCompany::id();
        $stored = $companyId === null ? collect() : DB::table('company_settings')->where('company_id', $companyId)->pluck('value', 'key');
        $values = [];

        foreach (self::DEFINITIONS as $key => [$default]) {
            $values[$key] = $stored->has($key) ? json_decode((string) $stored[$key], true) : $default;
        }

        return $values;
    }

    public function get(string $key, ?int $companyId = null): mixed
    {
        return $this->all($companyId)[$key] ?? self::DEFINITIONS[$key][0] ?? null;
    }

    /** Taille maximale d'un fichier déposé, en octets. */
    public function maxBytes(?int $companyId): int
    {
        return (int) $this->get('deposit.max_mb', $companyId) * 1024 * 1024;
    }

    /**
     * Enregistre des réglages ; chaque clé demande sa permission. Journalisé (avant, après).
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function update(array $changes, User $actor): array
    {
        $companyId = (int) $actor->company_id;
        $before = $this->all($companyId);
        $errors = [];

        foreach ($changes as $key => $value) {
            if (! array_key_exists($key, self::DEFINITIONS)) {
                $errors[$key] = 'Réglage inconnu.';

                continue;
            }

            [, $allowed, $permission] = self::DEFINITIONS[$key];

            if (! $actor->checkPermissionTo($permission->value)) {
                throw new AccessDeniedHttpException('Ce réglage n\'est pas modifiable avec votre profil.');
            }

            if ($allowed === null ? ! is_bool($value) : ! in_array($value, $allowed, true)) {
                $errors[$key] = $allowed === null ? 'Valeur attendue : oui ou non.' : 'Valeur non admise ('.implode(', ', $allowed).').';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $changed = array_filter($changes, fn ($value, $key) => $before[$key] !== $value, ARRAY_FILTER_USE_BOTH);

        foreach ($changed as $key => $value) {
            DB::table('company_settings')->updateOrInsert(
                ['company_id' => $companyId, 'key' => $key],
                ['value' => json_encode($value), 'updated_by' => $actor->id, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        if ($changed) {
            $this->audit->log(AuditEvent::SettingsUpdated, true, details: [
                'before' => array_intersect_key($before, $changed),
                'after' => $changed,
            ], actor: $actor);
        }

        return $this->all($companyId);
    }
}
