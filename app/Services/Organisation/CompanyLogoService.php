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
 * Logo d'une compagnie (étape C, décision M9).
 *
 * Le fichier est rangé sur le disque privé (`storage/app/private/logos/{compagnie}`), sous un
 * nom technique, et servi par l'API : aucun dossier public n'est nécessaire. Le remplacement
 * supprime l'ancien fichier. Chaque import, remplacement ou retrait est journalisé.
 */
class CompanyLogoService
{
    private const DISK = 'local';

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Company $company, UploadedFile $file, User $actor): Company
    {
        $previous = $company->logo_path;
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $path = $file->storeAs("logos/{$company->id}", Str::uuid().'.'.$extension, self::DISK);
        $company->forceFill(['logo_path' => $path])->save();

        if ($previous && $previous !== $path) {
            Storage::disk(self::DISK)->delete($previous);
        }

        $this->audit->log(AuditEvent::CompanyLogoUpdated, true, details: [
            'company' => $company->auditReference(),
            'replaced' => $previous !== null,
            'size' => $file->getSize(),
            'mime' => $file->getMimeType(),
        ], actor: $actor, companyId: $company->id);

        return $company;
    }

    public function remove(Company $company, User $actor): Company
    {
        if ($company->logo_path) {
            Storage::disk(self::DISK)->delete($company->logo_path);
            $company->forceFill(['logo_path' => null])->save();

            $this->audit->log(AuditEvent::CompanyLogoRemoved, true, details: [
                'company' => $company->auditReference(),
            ], actor: $actor, companyId: $company->id);
        }

        return $company;
    }

    /**
     * Réponse affichant le logo ; null si la compagnie n'en a pas.
     */
    public function response(Company $company): ?StreamedResponse
    {
        if (! $company->logo_path || ! Storage::disk(self::DISK)->exists($company->logo_path)) {
            return null;
        }

        return Storage::disk(self::DISK)->response($company->logo_path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
