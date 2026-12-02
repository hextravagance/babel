<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Models\Bibliotheque;
use App\Support\Babel\Presentation;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

class InfosController
{
    /** V20, A8 : tout ce dont l'application web a besoin au démarrage. */
    public function infos(Moteur $moteur): JsonResponse
    {
        $application = config('bibliotheque.application_web');

        return response()->json([
            'identifiant' => config('bibliotheque.identifiant'),
            'nom' => config('bibliotheque.nom'),
            'description' => (string) config('bibliotheque.description'),
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('bibliotheque.contrat'),
            'application_web' => is_string($application) && $application !== '' ? $application : null,
            'inscriptions_ouvertes' => (bool) config('bibliotheque.inscriptions_ouvertes'),
            'constantes' => [
                'alphabet' => Moteur::ALPHABET,
                'longueur_page' => Moteur::LONGUEUR_PAGE,
                'murs' => Moteur::MURS,
                'etageres' => Moteur::ETAGERES,
                'volumes' => Moteur::VOLUMES,
                'pages' => Moteur::PAGES,
                'longueur_max_hexagone' => Moteur::LONGUEUR_MAX_HEXAGONE,
                'dernier_hexagone' => self::dernierHexagone(),
            ],
            'limites' => [
                'taille_lot_max' => 50,
                'annotation_max' => 2000,
                'motif_signalement_max' => 500,
                'nom_collection_max' => 100,
                'description_collection_max' => 1000,
                'pseudo_max' => 30,
                'mot_de_passe_min' => 8,
                'duree_lien_visiteur_jours' => max(1, (int) config('bibliotheque.duree_lien_visiteur_jours')),
                'import_max_octets' => 10485760,
            ],
            'reseau' => ['delai_pair_ms' => 2000],
            'temps_reel' => config('bibliotheque.temps_reel'),
        ]);
    }

    /** A9 (vue publique) : les bibliothèques connues, la nôtre en premier. Aucun appel réseau. */
    public function bibliotheques(): JsonResponse
    {
        $application = config('bibliotheque.application_web');

        $elements = [[
            'identifiant' => config('bibliotheque.identifiant'),
            'nom' => config('bibliotheque.nom'),
            'description' => (string) config('bibliotheque.description'),
            'est_locale' => true,
            'etat' => 'en_ligne',
            'dernier_contact_le' => null,
            'cle_changee_le' => null,
            'application_web' => is_string($application) && $application !== '' ? $application : null,
        ]];

        foreach (Bibliotheque::query()->orderBy('identifiant')->get() as $b) {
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

    /**
     * Le nom du dernier hexagone, en base 36 : il ne contient que la page w1-s1-v1:1.
     * Il y a 29^3200 pages, rangées par 4 × 5 × 32 × 410 par hexagone.
     */
    private static function dernierHexagone(): string
    {
        static $valeur = null;

        return $valeur ??= gmp_strval(gmp_div_q(
            gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE),
            Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES,
        ), 36);
    }
}