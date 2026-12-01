<?php

namespace App\Jobs;

use App\Models\DocumentVersion;
use App\Services\Documents\Processing\DocumentProcessor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Traitement en arrière-plan d'une version de document (étape 3) : antivirus différé, aperçu des
 * fichiers Office, texte extrait chiffré, index de recherche et valeurs proposées. Lancé après
 * chaque dépôt, nouvelle version ou restauration, et par la commande ged:documents-process.
 *
 * Seul l'identifiant de la version circule dans la file : jamais de contenu ni de clé.
 */
class ProcessDocumentVersion implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $versionId, public readonly bool $force = false)
    {
        // File en base de données : la tâche est insérée dans la transaction de la requête, donc
        // invisible jusqu'à sa validation et annulée avec elle (pas d'écriture séparée, plus rapide).
        // Autres files (Redis, synchrone) : envoi après la validation.
        if (config('queue.default') !== 'database') {
            $this->afterCommit();
        }
    }

    public function uniqueId(): string
    {
        return 'document-version-'.$this->versionId;
    }

    public function handle(DocumentProcessor $processor): void
    {
        $version = DocumentVersion::query()->find($this->versionId);

        if ($version !== null) {
            $processor->process($version, $this->force);
        }
    }
}
