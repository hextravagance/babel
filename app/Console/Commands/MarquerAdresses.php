<?php

namespace App\Console\Commands;

use App\Services\Babel\MarquageTextesBannis;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * La tâche de fond de la règle 18 : relit chez leur bibliothèque les adresses pas encore vérifiées
 * contre nos textes bannis appliqués, et les marque. Un pair qui ne répond pas sera revu au passage suivant.
 */
#[Signature('babel:marquer')]
#[Description('Vérifie les adresses en attente contre les textes bannis appliqués')]
class MarquerAdresses extends Command
{
    public function handle(MarquageTextesBannis $marquage): int
    {
        $bilan = $marquage->verifierEnAttente();
        $this->info("{$bilan['verifiees']} adresse(s) vérifiée(s), {$bilan['en_attente']} en attente d'un pair qui ne répond pas.");

        return self::SUCCESS;
    }
}
