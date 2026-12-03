<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Api\V1\Reseau\Pagination;
use App\Models\Recherche;
use App\Models\Vote;
use App\Support\Babel\Presentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HistoriqueController
{
    /** M8 : l'historique des recherches, de la plus récente à la plus ancienne. */
    public function recherches(Request $request): JsonResponse
    {
        $requete = $request->user()->recherches()->orderByDesc('created_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (Recherche $r) => Presentation::recherche($r)));
    }

    public function viderRecherches(Request $request): Response
    {
        $request->user()->recherches()->delete();

        return response()->noContent();
    }

    public function supprimerRecherche(Request $request, string $id): Response
    {
        $recherche = ctype_digit($id) ? Recherche::query()->find($id) : null;
        // Celle d'un autre membre répond comme une recherche inconnue (404)
        if ($recherche === null || $request->user()->cannot('delete', $recherche)) {
            throw ErreurApi::introuvable('id');
        }
        $recherche->delete();

        return response()->noContent();
    }

    /** M7 : les votes du membre, du plus récent au plus ancien. */
    public function votes(Request $request): JsonResponse
    {
        $requete = $request->user()->votes()->orderByDesc('updated_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (Vote $v) => Presentation::vote($v)));
    }
}
