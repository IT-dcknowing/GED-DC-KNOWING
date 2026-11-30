<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\Organisation\ExerciseService;
use App\Services\Organisation\FolderService;
use Illuminate\Console\Command;

/**
 * Ouvre l'exercice d'une année pour chaque client actif (lot 2.3, Q-10, décision E2).
 *
 * Planifiée chaque 1er janvier (routes/console.php). Rejouable sans doublon : un exercice
 * existant n'est jamais recréé. En production, la tâche planifiée du serveur doit lancer
 * « php artisan schedule:run » chaque minute (lot 7.1).
 */
class OpenExercises extends Command
{
    protected $signature = 'ged:exercises-open {--year= : Année à ouvrir (par défaut : année en cours)}';

    protected $description = 'Ouvre l\'exercice de l\'année pour chaque client actif';

    public function handle(ExerciseService $exercises, FolderService $folders): int
    {
        $year = $this->option('year') !== null ? (int) $this->option('year') : (int) now()->year;

        if ($year < 2000 || $year > (int) now()->year + 1) {
            $this->components->error("Année refusée : {$year}. Indiquez une année entre 2000 et ".(now()->year + 1).'.');

            return self::INVALID;
        }

        $folders->ensureReferenceTree();

        $opened = 0;
        $existing = 0;

        Client::query()->where('is_active', true)->orderBy('id')->each(function (Client $client) use ($exercises, $year, &$opened, &$existing) {
            $exercises->open($client, $year, null) === null ? $existing++ : $opened++;
        });

        $this->components->info("Exercice {$year} : {$opened} ouvert(s), {$existing} déjà existant(s).");

        return self::SUCCESS;
    }
}
