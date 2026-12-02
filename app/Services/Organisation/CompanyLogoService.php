<?php

namespace App\Services\Organisation;

use App\Enums\AuditEvent;
use App\Models\Company;
use App\Models\User;
use App\Services\Security\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Images d'une compagnie : logo (étape C, décision M9) et cachet (fiche d'identité, 02/12/2026).
 *
 * Le fichier est rangé sur le disque privé (`storage/app/private/logos/{compagnie}` ou
 * `stamps/{compagnie}`), sous un nom technique, et servi par l'API : aucun dossier public n'est
 * nécessaire. Le remplacement supprime l'ancien fichier. Chaque import, remplacement ou retrait
 * est journalisé.
 */
class CompanyLogoService
{
    private const DISK = 'local';

    /** Colonne, dossier et événements de chaque image. */
    private const KINDS = [
        'logo' => ['logo_path', 'logos', AuditEvent::CompanyLogoUpdated, AuditEvent::CompanyLogoRemoved],
        'stamp' => ['stamp_path', 'stamps', AuditEvent::CompanyStampUpdated, AuditEvent::CompanyStampRemoved],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Company $company, UploadedFile $file, User $actor, string $kind = 'logo'): Company
    {
        [$column, $directory, $updated] = self::KINDS[$kind];
        $previous = $company->{$column};
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $path = $file->storeAs("{$directory}/{$company->id}", Str::uuid().'.'.$extension, self::DISK);
        $company->forceFill([$column => $path])->save();

        if ($previous && $previous !== $path) {
            Storage::disk(self::DISK)->delete($previous);
        }

        $this->audit->log($updated, true, details: [
            'company' => $company->auditReference(),
            'replaced' => $previous !== null,
            'size' => $file->getSize(),
            'mime' => $file->getMimeType(),
        ], actor: $actor, companyId: $company->id);

        return $company;
    }

    public function remove(Company $company, User $actor, string $kind = 'logo'): Company
    {
        [$column, , , $removed] = self::KINDS[$kind];

        if ($company->{$column}) {
            Storage::disk(self::DISK)->delete($company->{$column});
            $company->forceFill([$column => null])->save();

            $this->audit->log($removed, true, details: [
                'company' => $company->auditReference(),
            ], actor: $actor, companyId: $company->id);
        }

        return $company;
    }

    /**
     * Réponse affichant l'image ; null si la compagnie n'en a pas.
     */
    public function response(Company $company, string $kind = 'logo'): ?StreamedResponse
    {
        $path = $company->{self::KINDS[$kind][0]};

        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return Storage::disk(self::DISK)->response($path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
