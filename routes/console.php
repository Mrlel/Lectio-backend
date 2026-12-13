<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels d'objectifs : chaque heure, pour les lecteurs dont il est l'heure choisie.
Schedule::command('lectio:rappels-objectifs')->hourly()->withoutOverlapping();

// Hébergement mutualisé (aucun processus permanent) : la file d'attente (e-mails,
// couvertures) est vidée chaque minute par le planificateur, lancé par la tâche cron.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3')->everyMinute()->withoutOverlapping();
