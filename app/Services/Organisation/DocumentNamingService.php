<?php

namespace App\Services\Organisation;

use Illuminate\Support\Str;

/**
 * Nommage automatique des fichiers déposés (décision X4 du 29/11/2026).
 *
 * Format : AAAA-MM-JJ_PROPRIETAIRE_TYPE_TIERS_LIBELLE.ext
 * - PROPRIETAIRE : code du client, ou CAB pour l'Espace Cabinet ;
 * - TIERS : fournisseur, banque, administration… ou « Divers » ;
 * - TIERS et LIBELLE sans accents, mots séparés par des tirets (« _ » reste le séparateur).
 * Le statut du document n'entre pas dans le nom.
 */
class DocumentNamingService
{
    public const CABINET_OWNER = 'CAB';

    public function name(string $date, string $owner, string $typeCode, ?string $tiers, string $label, string $extension): string
    {
        $base = implode('_', [
            substr($date, 0, 10),
            $this->part($owner, 'CLIENT'),
            $this->part($typeCode, 'TYPE'),
            $this->part((string) $tiers, 'Divers'),
            $this->part($label, 'document'),
        ]);

        // Limite raisonnable pour les systèmes de fichiers (255 caractères avec l'extension).
        return Str::limit($base, 240, '').'.'.strtolower($extension);
    }

    private function part(string $value, string $fallback): string
    {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii($value)), '-');

        return $slug === '' ? $fallback : Str::limit($slug, 80, '');
    }
}
