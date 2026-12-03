<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Exceptions\ErreurApi;
use App\Models\ActiviteJour;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PageController
{
    /** B1, F1 : lire une page. Une page n'est jamais masquée, même si elle contient un texte banni. */
    public function show(Moteur $moteur, string $adresse): JsonResponse
    {
        try {
            $texte = $moteur->lire($adresse);
        } catch (ErreurMoteur $e) {
            throw ErreurApi::depuisMoteur($e);
        }

        ActiviteJour::compter('pages_lues');

        return response()->json([
            'bibliotheque' => config('bibliotheque.identifiant'),
            'adresse' => $adresse,
            'texte' => $texte,
        ]);
    }

    /** B1 : jusqu'à 50 pages en un appel. Une adresse refusée n'empêche pas les autres. */
    public function lectures(Request $request, Moteur $moteur): JsonResponse
    {
        $adresses = $request->input('adresses');

        if (! is_array($adresses) || ! array_is_list($adresses) || count($adresses) < 1 || count($adresses) > 50) {
            throw ErreurApi::parametreInvalide('adresses', 'Les adresses doivent former une liste de 1 à 50 éléments.');
        }

        $elements = [];
        foreach ($adresses as $adresse) {
            // ConvertEmptyStringsToNull : une adresse vide arrive en null, le moteur la refusera.
            $adresse = is_string($adresse) ? $adresse : '';

            try {
                $elements[] = ['adresse' => $adresse, 'texte' => $moteur->lire($adresse), 'erreurs' => null];
            } catch (ErreurMoteur $e) {
                $elements[] = ['adresse' => $adresse, 'texte' => null, 'erreurs' => $e->versTableau()];
            }
        }

        ActiviteJour::compter('pages_lues', count(array_filter($elements, fn (array $e): bool => $e['texte'] !== null)));

        return response()->json([
            'bibliotheque' => config('bibliotheque.identifiant'),
            'elements' => $elements,
        ]);
    }
}
