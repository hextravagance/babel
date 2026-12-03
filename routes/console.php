<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// La bibliothèque s'annonce à l'annuaire toutes les 5 minutes (php artisan schedule:work en développement).
// Sans annuaire ni secret configurés, la commande échoue proprement et n'envoie rien.
Schedule::command('babel:annoncer')->everyFiveMinutes()->withoutOverlapping();

// Règle 18 : les adresses d'ailleurs pas encore vérifiées contre nos textes bannis sont relues chez leur pair.
Schedule::command('babel:marquer')->everyFiveMinutes()->withoutOverlapping();
