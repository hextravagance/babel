<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Services\Babel\FiltreTextesBannis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PagePopulaireController
{
    public function __construct(private readonly FiltreTextesBannis $filtre) {}

    /**
     * B4 : les pages les plus populaires, de la plus populaire à la moins populaire.
     * Le score est un total anonyme (votes + marque-pages) : jamais qui a voté ou gardé la page.
     */
    public function __invoke(Request $request): JsonResponse
    {
        ['taille' => $taille] = Pagination::lire($request, avecLot: false);

        // Un vote pèse +1 ou -1 ; un marque-page pèse +1. Le score est le total anonyme par page.
        $lignes = DB::query()
            ->fromSub(
                DB::table('votes')->select('bibliotheque', 'adresse')->selectRaw('valeur as poids')
                    ->unionAll(DB::table('marque_pages')->select('bibliotheque', 'adresse')->selectRaw('1 as poids')),
                'signaux',
            )
            ->selectRaw('bibliotheque, adresse, sum(poids) as score')
            ->groupBy('bibliotheque', 'adresse')
            ->orderByDesc('score')
            ->orderBy('bibliotheque')
            ->orderBy('adresse')
            ->limit(1000)
            ->get();

        $elements = [];
        foreach ($lignes as $ligne) {
            if ($this->filtre->estMarquee($ligne->bibliotheque, $ligne->adresse)) {
                continue;
            }

            $elements[] = [
                'bibliotheque' => $ligne->bibliotheque,
                'adresse' => $ligne->adresse,
                'score' => (int) $ligne->score,
            ];

            if (count($elements) === $taille) {
                break;
            }
        }

        return response()->json(['elements' => $elements]);
    }
}
