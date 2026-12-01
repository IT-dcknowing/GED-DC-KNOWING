<?php

namespace App\Services\Organisation;

use App\Models\Company;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Quota de stockage par compagnie (étape 2, décision B4 du 01/12/2026).
 *
 * - Espace utilisé : somme des tailles en clair de toutes les versions de documents de la compagnie,
 *   corbeille comprise (les fichiers de la corbeille restent sur le disque). Les logos n'entrent pas
 *   dans le calcul.
 * - Quota fixé par le Super Administrateur de la plateforme (module Compagnies) ; vide : illimité.
 * - Un dépôt, une nouvelle version ou une restauration qui ferait dépasser le quota est refusé.
 * - Alerte aux Responsables GED et aux Administrateurs de compagnie quand l'espace utilisé franchit 80 %.
 */
class StorageQuotaService
{
    public const ALERT_PERCENT = 80;

    private const GB = 1024 * 1024 * 1024;

    public function __construct(private readonly NotificationService $notifications) {}

    public function usedBytes(int $companyId): int
    {
        return (int) DocumentVersion::query()->where('company_id', $companyId)->sum('size_bytes');
    }

    public function quotaBytes(int $companyId): ?int
    {
        $gb = Company::query()->whereKey($companyId)->value('storage_quota_gb');

        return $gb === null ? null : (int) $gb * self::GB;
    }

    /**
     * @return array{used_bytes: int, quota_bytes: int|null, percent: int|null, alert_percent: int}
     */
    public function summary(int $companyId): array
    {
        $used = $this->usedBytes($companyId);
        $quota = $this->quotaBytes($companyId);

        return [
            'used_bytes' => $used,
            'quota_bytes' => $quota,
            'percent' => $quota ? (int) min(100, floor($used * 100 / $quota)) : null,
            'alert_percent' => self::ALERT_PERCENT,
        ];
    }

    /**
     * Refuse l'ajout de $incoming octets s'il fait dépasser le quota. Renvoie l'espace utilisé avant
     * l'ajout (pour l'alerte de franchissement).
     *
     * @throws ValidationException
     */
    public function ensureRoom(int $companyId, int $incoming, string $field): int
    {
        $used = $this->usedBytes($companyId);
        $quota = $this->quotaBytes($companyId);

        if ($quota !== null && $used + $incoming > $quota) {
            throw ValidationException::withMessages([$field => 'Quota de stockage atteint : '.self::format($used).' utilisés sur '.self::format($quota)
                .', ce dépôt de '.self::format($incoming).' le dépasserait. Le Super Administrateur de la plateforme peut augmenter le quota.']);
        }

        return $used;
    }

    /**
     * Après un ajout : alerte si l'espace utilisé vient de franchir le seuil de 80 %.
     */
    public function afterGrowth(int $companyId, int $usedBefore, User $actor): void
    {
        $quota = $this->quotaBytes($companyId);

        if ($quota === null) {
            return;
        }

        $threshold = $quota * self::ALERT_PERCENT / 100;
        $used = $this->usedBytes($companyId);

        if ($usedBefore < $threshold && $used >= $threshold) {
            $this->notifications->storageAlert($companyId, $actor, (int) floor($used * 100 / $quota), self::format($used), self::format($quota));
        }
    }

    public static function format(int $bytes): string
    {
        if ($bytes >= self::GB) {
            return number_format($bytes / self::GB, 1, ',', ' ').' Go';
        }

        return number_format(max(0.1, $bytes / (1024 * 1024)), 1, ',', ' ').' Mo';
    }
}
