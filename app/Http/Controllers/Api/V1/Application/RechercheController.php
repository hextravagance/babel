<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Events\RechercheReseauTerminee;
use App\Exceptions\ErreurApi;
use App\Jobs\InterrogerPair;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Services\Babel\Diffusion;
use App\Services\Babel\Recherches;
use App\Support\Babel\Entree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RechercheController
{
    public function __construct(private readonly Recherches $recherches) {}

    /** V4, V5, V6, M8 : comme POST /recherches ; un membre garde la recherche dans son historique. */
    public function locale(Request $request): JsonResponse
    {
        $resultat = $this->recherches->chercher($request->input('texte'), $request->input('mode'));

        $this->enregistrer($request, $resultat, 'locale');

        return response()->json(['bibliotheque' => config('bibliotheque.identifiant')] + $resultat);
    }

    /**
     * V15 : lance la recherche sur tout le réseau et répond tout de suite (202). Une tâche par pair
     * en ligne ; leur résultat arrive dans l'état lisible sur GET /app/recherches-reseau/{id}.
     */
    public function lancerReseau(Request $request): JsonResponse
    {
        $donnees = Entree::valider($request, [
            'identifiant' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/'],
        ]);
        $identifiant = $donnees['identifiant'];

        $resultat = $this->recherches->chercher($request->input('texte'), $request->input('mode'));

        $pairs = Bibliotheque::query()->pairs()->whereNotNull('url')->orderBy('identifiant')->get();
        $interroges = $pairs->where('etat', '!=', 'hors_ligne')->pluck('identifiant')->values()->all();
        $absents = $pairs->where('etat', 'hors_ligne')->pluck('identifiant')->values()->all();

        $etat = [
            'identifiant' => $identifiant,
            'texte_normalise' => $resultat['texte_normalise'],
            'mode' => $resultat['mode'],
            'etat' => $interroges === [] ? 'terminee' : 'en_cours',
            'locale' => ['bibliotheque' => config('bibliotheque.identifiant'), 'adresse' => $resultat['adresse']],
            'interroges' => $interroges,
            'absents' => $absents,
            'resultats' => [],
            'lancee_le' => now()->toIso8601String(),
        ];

        // Cache::add est atomique : un identifiant déjà pris donne 409.
        if (! Cache::add(InterrogerPair::cle($identifiant), $etat, now()->addHour())) {
            throw ErreurApi::une(409, 'ERR_ALREADY_EXISTS', 'identifiant', 'Une recherche utilise déjà cet identifiant.');
        }

        $this->enregistrer($request, $resultat, 'reseau');

        foreach ($interroges as $pair) {
            InterrogerPair::dispatch($identifiant, $pair, $resultat['texte_normalise'], $resultat['mode'])->afterResponse();
        }
        if ($interroges === []) {
            // Aucun pair à interroger : le bilan part tout de suite à l'application déjà abonnée.
            Diffusion::envoyer(RechercheReseauTerminee::depuis($etat));
        }

        return response()->json([
            'identifiant' => $identifiant,
            'texte_normalise' => $resultat['texte_normalise'],
            'mode' => $resultat['mode'],
            'locale' => $etat['locale'],
            'interroges' => $interroges,
            'absents' => $absents,
            'delai_pair_ms' => 2000,
            'canal' => 'recherche-reseau.'.$identifiant,
        ], 202);
    }

    /** L'état d'une recherche réseau, gardé en cache au moins 10 minutes. */
    public function etatReseau(string $identifiant): JsonResponse
    {
        $etat = Cache::get(InterrogerPair::cle($identifiant));
        if (! is_array($etat)) {
            throw ErreurApi::introuvable('identifiant');
        }

        return response()->json($etat);
    }

    /** @param array{texte_normalise: string, mode: string, adresse: string} $resultat */
    private function enregistrer(Request $request, array $resultat, string $portee): void
    {
        $user = $request->user('sanctum');
        if ($user !== null) {
            Recherche::create(['user_id' => $user->id, 'texte' => $resultat['texte_normalise'], 'mode' => $resultat['mode'], 'portee' => $portee]);
        }
    }
}
