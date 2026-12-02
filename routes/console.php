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

/*
| Hébergement sans processus permanent (cPanel mutualisé) : la file de traitements est vidée chaque
| minute par le planificateur (GED_QUEUE_VIA_SCHEDULER=true). Sur un serveur dédié, préférer un
| « php artisan queue:work » supervisé et laisser cette option à false.
*/
if (config('processing.queue_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(15);
}
