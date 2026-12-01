<?php

namespace App\Console\Commands;

use App\Jobs\ProcessDocumentVersion;
use App\Models\DocumentVersion;
use App\Services\Documents\Processing\DocumentProcessor;
use App\Services\Documents\Processing\ScanResult;
use Illuminate\Console\Command;
use Throwable;

/**
 * Traitements en arrière-plan des fichiers (étape 3) : antivirus différé, texte extrait, index de
 * recherche, aperçu des fichiers Office. Sans option, seules les versions en attente sont traitées
 * (fichiers non analysés, texte en attente) : c'est ce que fait la tâche planifiée.
 */
class ProcessDocuments extends Command
{
    protected $signature = 'ged:documents-process
        {--all : Retraite toutes les versions (après l\'installation d\'un outil, par exemple)}
        {--sync : Traite immédiatement, sans passer par la file}';

    protected $description = 'Analyse, indexe et convertit les fichiers documentaires en attente';

    public function handle(DocumentProcessor $processor): int
    {
        $query = DocumentVersion::query()->orderBy('id');

        if (! $this->option('all')) {
            $query->where(fn ($q) => $q->where('scan_status', ScanResult::NOT_SCANNED)->orWhere('text_status', 'en_attente'));
        }

        $total = (clone $query)->count();
        $this->components->info("Versions à traiter : {$total}.");
        $failed = 0;

        $query->each(function (DocumentVersion $version) use ($processor, &$failed) {
            if (! $this->option('sync')) {
                ProcessDocumentVersion::dispatch($version->id, (bool) $this->option('all'));

                return;
            }

            try {
                $processor->process($version, (bool) $this->option('all'));
                $fresh = $version->fresh();
                $this->line("  version {$version->id} : antivirus {$fresh?->scan_status}, texte {$fresh?->text_status}".($fresh?->preview_status ? ", aperçu {$fresh->preview_status}" : ''));
            } catch (Throwable $e) {
                $failed++;
                $this->components->error("Version {$version->id} : ".$e->getMessage());
            }
        });

        $this->components->info($this->option('sync') ? 'Traitement terminé, '.$failed.' échec(s).' : 'Traitements placés dans la file (php artisan queue:work).');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
