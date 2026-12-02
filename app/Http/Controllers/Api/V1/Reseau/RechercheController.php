<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Services\Babel\Recherches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RechercheController
{
    /**
     * B2, F2 : l'adresse d'une page qui contient le texte. Le texte est normalisé (F3) avant le
     * moteur et renvoyé tel qu'il a été cherché. Rien n'est enregistré.
     *
     * Les contrôles s'arrêtent à la première erreur : mode, texte vide, longueur.
     */
    public function __invoke(Request $request, Recherches $recherches): JsonResponse
    {
        $resultat = $recherches->chercher($request->input('texte'), $request->input('mode'));

        return response()->json(['bibliotheque' => config('bibliotheque.identifiant')] + $resultat);
    }
}
