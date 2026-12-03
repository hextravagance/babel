<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Models\Adresse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PagePopulaireController
{
    /**
     * B4 : les pages les plus populaires, de la plus populaire à la moins populaire.
     * Le score est un total anonyme (votes + marque-pages) : jamais qui a voté ou gardé la page.
     * Il se calcule à la demande et n'est pas stocké (règle 10).
     */
    public function __invoke(Request $request): JsonResponse
    {
        ['taille' => $taille] = Pagination::lire($request, avecLot: false);

        // Un vote pèse +1 ou -1 ; un marque-page pèse +1. Le score est le total anonyme par adresse.
        $scores = DB::query()
            ->fromSub(
                DB::table('votes')->select('adresse_id')->selectRaw('valeur as poids')
                    ->unionAll(DB::table('marque_pages')->select('adresse_id')->selectRaw('1 as poids')),
                'signaux',
            )
            ->selectRaw('adresse_id, sum(poids) as score')
            ->groupBy('adresse_id');

        // Une page marquée par un texte banni n'est pas montrée (règle 18).
        $lignes = DB::table('adresses')
            ->joinSub($scores, 'scores', 'scores.adresse_id', '=', 'adresses.id')
            ->join('bibliotheques', 'bibliotheques.id', '=', 'adresses.bibliotheque_id')
            ->whereNull('adresses.texte_banni_id')
            ->orderByDesc('scores.score')
            ->orderBy('bibliotheques.identifiant')
            ->orderBy('adresses.hexagone')->orderBy('adresses.mur')->orderBy('adresses.etagere')
            ->orderBy('adresses.volume')->orderBy('adresses.page')
            ->limit($taille)
            ->get(['adresses.id', 'scores.score']);

        $adresses = Adresse::query()->findMany($lignes->pluck('id'))->keyBy('id');

        return response()->json([
            'elements' => $lignes->map(fn (object $ligne): array => [
                'bibliotheque' => $adresses[$ligne->id]->identifiantBibliotheque(),
                'adresse' => $adresses[$ligne->id]->ecriture(),
                'score' => (int) $ligne->score,
            ])->all(),
        ]);
    }
}
