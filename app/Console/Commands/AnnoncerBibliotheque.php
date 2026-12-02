<?php

namespace App\Console\Commands;

use App\Services\Babel\Annuaire;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('babel:annoncer {--pairs : relire seulement la liste des pairs (GET /pairs), sans s\'annoncer}')]
#[Description("S'annonce à l'annuaire du réseau et met à jour la liste des bibliothèques pairs")]
class AnnoncerBibliotheque extends Command
{
    public function handle(Annuaire $annuaire): int
    {
        try {
            if ($this->option('pairs')) {
                $pairs = $annuaire->relire();
                $this->info('Liste des pairs relue : '.count($pairs).' bibliothèque(s).');
            } else {
                $resultat = $annuaire->annoncer();
                $pairs = $resultat['pairs'];

                $this->info("Annonce réussie : {$resultat['bibliotheque']['url']} (prochaine annonce dans {$resultat['annonce_suivante_s']} s).");
                foreach ($resultat['avertissements'] as $avertissement) {
                    $this->warn("Contrat : {$avertissement}");
                }
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($pairs as $pair) {
            $this->line(sprintf('  %s  %-24s %s', ($pair['en_ligne'] ?? false) ? 'en ligne  ' : 'hors ligne', $pair['identifiant'] ?? '?', $pair['url'] ?? ''));
        }

        return self::SUCCESS;
    }
}
