<?php

namespace App\Console\Commands;

use App\Models\DocumentVersion;
use App\Services\Documents\Crypto\DocumentIntegrityException;
use App\Services\Organisation\DocumentStorageService;
use Illuminate\Console\Command;

/**
 * Contrôle d'intégrité de tous les fichiers : chaque fichier chiffré est déchiffré en entier
 * en mémoire (rien n'est écrit) et chaque bloc authentifié. Aucun contenu n'est affiché.
 */
class VerifyDocuments extends Command
{
    protected $signature = 'ged:documents-verify';

    protected $description = 'Vérifie que chaque fichier documentaire est présent, lisible et intact';

    public function handle(DocumentStorageService $storage): int
    {
        $ok = 0;
        $plain = 0;
        $failed = 0;

        DocumentVersion::query()->with('document:id,company_id')->orderBy('id')->each(function (DocumentVersion $version) use ($storage, &$ok, &$plain, &$failed) {
            if (! $version->isEncrypted()) {
                $plain++;
                $this->components->warn("Version {$version->id} : fichier encore en clair (lancez ged:documents-encrypt).");

                return;
            }

            try {
                $size = 0;
                $storage->stream($version, function (string $chunk) use (&$size) {
                    $size += strlen($chunk);
                });

                if ($size !== (int) $version->size_bytes) {
                    throw new DocumentIntegrityException('taille restituée différente de la taille enregistrée.');
                }

                $ok++;
            } catch (DocumentIntegrityException $e) {
                $failed++;
                $this->components->error("Version {$version->id} (document {$version->document_id}) : ".$e->getMessage());
            }
        });

        $this->components->info("{$ok} fichier(s) intact(s), {$plain} en clair, {$failed} en erreur.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
