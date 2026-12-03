<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Models\Bibliotheque;
use App\Support\Babel\Presentation;
use App\Support\Babel\Reglages;
use App\Support\Babel\Valideur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

class InfosController
{
    /** V20, A8 : tout ce dont l'application web a besoin au démarrage. */
    public function infos(Moteur $moteur): JsonResponse
    {
        return response()->json([
            'identifiant' => config('bibliotheque.identifiant'),
            'nom' => Reglages::nom(),
            'description' => Reglages::description(),
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('bibliotheque.contrat'),
            'application_web' => Reglages::applicationWeb(),
            'inscriptions_ouvertes' => Reglages::inscriptionsOuvertes(),
            'constantes' => [
                'alphabet' => Moteur::ALPHABET,
                'longueur_page' => Moteur::LONGUEUR_PAGE,
                'murs' => Moteur::MURS,
                'etageres' => Moteur::ETAGERES,
                'volumes' => Moteur::VOLUMES,
                'pages' => Moteur::PAGES,
                'longueur_max_hexagone' => Moteur::LONGUEUR_MAX_HEXAGONE,
                'dernier_hexagone' => Valideur::dernierHexagone(),
            ],
            'limites' => [
                'taille_lot_max' => 50,
                'annotation_max' => 2000,
                'motif_signalement_max' => 500,
                'nom_collection_max' => 100,
                'description_collection_max' => 1000,
                'pseudo_max' => 30,
                'mot_de_passe_min' => 8,
                'duree_lien_visiteur_jours' => Reglages::dureeLienVisiteurJours(),
                'import_max_octets' => 10485760,
            ],
            'reseau' => ['delai_pair_ms' => 2000],
            'temps_reel' => config('bibliotheque.temps_reel'),
        ]);
    }

    /** A9 (vue publique) : les bibliothèques connues, la nôtre en premier. Aucun appel réseau. */
    public function bibliotheques(): JsonResponse
    {
        $elements = [[
            'identifiant' => config('bibliotheque.identifiant'),
            'nom' => Reglages::nom(),
            'description' => Reglages::description(),
            'est_locale' => true,
            'etat' => 'en_ligne',
            'dernier_contact_le' => null,
            'cle_changee_le' => null,
            'application_web' => Reglages::applicationWeb(),
        ]];

        foreach (Bibliotheque::query()->pairs()->whereNotNull('url')->orderBy('identifiant')->get() as $b) {
            $elements[] = [
                'identifiant' => $b->identifiant,
                'nom' => $b->nom,
                'description' => (string) $b->description,
                'est_locale' => false,
                'etat' => $b->etat,
                'dernier_contact_le' => Presentation::date($b->dernier_contact_le),
                'cle_changee_le' => Presentation::date($b->cle_changee_le),
                'application_web' => $b->application_web,
            ];
        }

        return response()->json(['elements' => $elements]);
    }
}
