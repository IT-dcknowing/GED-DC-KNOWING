<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Exercices annuels (lot 2.3, Q-10) : l'exercice de la nouvelle année est ouvert
| pour chaque client actif le 1er janvier. Commande rejouable sans doublon.
*/
Schedule::command('ged:exercises-open')->yearlyOn(1, 1, '00:05')->withoutOverlapping();

/*
| Synthèse hebdomadaire (Paramètres : notify.digest, décision N3) : chaque lundi à 7 h,
| pour les compagnies qui l'ont activée.
*/
Schedule::command('ged:weekly-digest')->weeklyOn(1, '07:00')->withoutOverlapping();

/*
| Traitements des documents (étape 3) : fichiers non analysés par l'antivirus (service indisponible
| au dépôt) et textes en attente, repris toutes les 30 minutes.
*/
Schedule::command('ged:documents-process')->everyThirtyMinutes()->withoutOverlapping();
