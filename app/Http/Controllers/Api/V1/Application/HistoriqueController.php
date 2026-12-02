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
        $requete = Recherche::query()->where('user_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (Recherche $r) => Presentation::recherche($r)));
    }

    public function viderRecherches(Request $request): Response
    {
        Recherche::query()->where('user_id', $request->user()->id)->delete();

        return response()->noContent();
    }

    public function supprimerRecherche(Request $request, string $id): Response
    {
        $recherche = ctype_digit($id) ? Recherche::query()->where('user_id', $request->user()->id)->find($id) : null;
        ($recherche ?? throw ErreurApi::introuvable('id'))->delete();

        return response()->noContent();
    }

    /** M7 : les votes du membre, du plus récent au plus ancien. */
    public function votes(Request $request): JsonResponse
    {
        $requete = Vote::query()->where('user_id', $request->user()->id)->orderByDesc('updated_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (Vote $v) => Presentation::vote($v)));
    }
}
