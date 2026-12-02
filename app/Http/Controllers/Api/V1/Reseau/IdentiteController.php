<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

class IdentiteController
{
    /** B6 : qui êtes-vous, et votre clé a-t-elle changé ? */
    public function __invoke(Moteur $moteur): JsonResponse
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
        ]);
    }
}
