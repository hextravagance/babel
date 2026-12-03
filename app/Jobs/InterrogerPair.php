<?php

namespace App\Jobs;

use App\Events\RechercheReseauTerminee;
use App\Events\ResultatRechercheReseau;
use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Services\Babel\Diffusion;
use App\Services\Babel\PairClient;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

/**
 * V15 : une tâche par pair d'une recherche réseau. Appelle POST /recherches chez lui (2 secondes
 * au plus), vérifie la réponse contre le contrat, range le résultat dans l'état de la recherche
 * et marque la recherche terminée quand tous les pairs ont répondu.
 */
class InterrogerPair
{
    use Dispatchable;

    public function __construct(
        public readonly string $identifiantRecherche,
        public readonly string $pair,
        public readonly string $texteNormalise,
        public readonly string $mode,
    ) {}

    public static function cle(string $identifiant): string
    {
        return 'recherche-reseau.'.$identifiant;
    }

    public function handle(PairClient $client): void
    {
        $pair = Bibliotheque::query()->pairs()->where('identifiant', $this->pair)->first();

        $statut = 'sans_reponse';
        $adresse = null;
        $texte = null;

        if ($pair !== null) {
            try {
                $reponse = $client->post($pair, '/recherches', ['texte' => $this->texteNormalise, 'mode' => $this->mode]);
                $adresseRecue = $reponse['adresse'] ?? null;
                $texteRecu = $reponse['texte_normalise'] ?? null;

                if (is_string($adresseRecue) && preg_match('/^(0|[1-9a-z][0-9a-z]{0,3003})-w[1-4]-s[1-5]-v([1-9]|[12][0-9]|3[0-2]):([1-9]|[1-9][0-9]|[1-3][0-9]{2}|40[0-9]|410)$/', $adresseRecue) === 1 && is_string($texteRecu)) {
                    [$statut, $adresse, $texte] = ['trouve', $adresseRecue, $texteRecu];
                } else {
                    $client->echec($pair);
                }
            } catch (ErreurApi $e) {
                $statut = $e->statut === 503 ? 'occupe' : 'sans_reponse';
            }
        }

        $resultat = [
            'bibliotheque' => $this->pair,
            'statut' => $statut,
            'adresse' => $adresse,
            'texte_normalise' => $texte,
            'recu_le' => now()->toIso8601String(),
        ];

        // L'état rangé, ou null si la recherche a expiré entre-temps
        $etat = Cache::lock(self::cle($this->identifiantRecherche).'.verrou', 10)->block(5, function () use ($resultat) {
            $etat = Cache::get(self::cle($this->identifiantRecherche));
            if (! is_array($etat)) {
                return null;
            }

            $etat['resultats'][] = $resultat;
            if (count($etat['resultats']) >= count($etat['interroges'])) {
                $etat['etat'] = 'terminee';
            }

            Cache::put(self::cle($this->identifiantRecherche), $etat, now()->addHour());

            return $etat;
        });

        if (! is_array($etat)) {
            return;
        }

        // Temps réel (V15) : le résultat de ce pair, puis le bilan si c'était le dernier.
        Diffusion::envoyer(new ResultatRechercheReseau($this->identifiantRecherche, $resultat));
        if ($etat['etat'] === 'terminee') {
            Diffusion::envoyer(RechercheReseauTerminee::depuis($etat));
        }
    }
}
