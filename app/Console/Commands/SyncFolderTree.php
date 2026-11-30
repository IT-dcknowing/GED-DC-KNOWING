<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\Organisation\FolderService;
use Illuminate\Console\Command;

/**
 * Crée l'arborescence de référence et le dossier documentaire de chaque client.
 * Utile après une mise à jour, sans relancer tous les jeux de données.
 */
class SyncFolderTree extends Command
{
    protected $signature = 'ged:folders-sync';

    protected $description = 'Crée l\'arborescence de référence et le dossier de chaque client';

    public function handle(FolderService $folders): int
    {
        $folders->ensureReferenceTree();

        $created = 0;

        Client::query()->orderBy('id')->each(function (Client $client) use ($folders, &$created) {
            if ($folders->createForClient($client)->wasRecentlyCreated) {
                $created++;
            }
        });

        $this->components->info("Arborescence vérifiée. {$created} dossier(s) client créé(s).");

        return self::SUCCESS;
    }
}
