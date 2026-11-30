<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Services\Organisation\FolderService;
use Illuminate\Database\Seeder;

/**
 * Arborescence de référence et dossiers des clients existants (lot 2.2).
 *
 * Relançable : aucun doublon, les dossiers déjà présents ne sont pas modifiés.
 */
class FolderTreeSeeder extends Seeder
{
    public function run(FolderService $folders): void
    {
        $folders->ensureReferenceTree();

        Client::query()->orderBy('id')->each(function (Client $client) use ($folders) {
            $folders->createForClient($client);
        });
    }
}
