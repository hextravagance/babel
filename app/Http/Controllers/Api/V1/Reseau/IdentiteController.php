<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Support\Babel\Reglages;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

class IdentiteController
{
    /** B6 : qui êtes-vous, et votre clé a-t-elle changé ? */
    public function __invoke(Moteur $moteur): JsonResponse
    {
        return response()->json([
            'identifiant' => config('bibliotheque.identifiant'),
            'nom' => Reglages::nom(),
            'description' => Reglages::description(),
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('bibliotheque.contrat'),
            'application_web' => Reglages::applicationWeb(),
        ]);
    }
}
