<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Exceptions\ErreurApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

/**
 * Les paramètres `lot` et `taille` des listes. Mal écrits ou hors limites, ils sont refusés :
 * on ne les corrige pas.
 */
final class Pagination
{
    /**
     * Un lot d'une requête : { lot, taille, total, elements }.
     *
     * @param  Builder<*>|Relation<*, *, *>  $requete  une requête, ou une relation du membre ($user->collections())
     * @param  callable(mixed): array<string, mixed>  $vers
     * @return array{lot: int, taille: int, total: int, elements: list<array<string, mixed>>}
     */
    public static function liste(Builder|Relation $requete, Request $request, callable $vers): array
    {
        ['lot' => $lot, 'taille' => $taille] = self::lire($request);

        return [
            'lot' => $lot,
            'taille' => $taille,
            'total' => (clone $requete)->count(),
            'elements' => array_values($requete->forPage($lot, $taille)->get()->map($vers)->all()),
        ];
    }

    /** @return array{lot: int, taille: int} */
    public static function lire(Request $request, bool $avecLot = true): array
    {
        $erreurs = [];
        $lot = 1;
        $taille = 20;

        if ($avecLot) {
            $brut = $request->query('lot');
            if ($brut !== null && $brut !== '') {
                if (is_string($brut) && preg_match('/^[1-9][0-9]{0,8}$/', $brut) === 1) {
                    $lot = (int) $brut;
                } else {
                    $erreurs[] = ['code' => 'ERR_INVALID_PARAMETER', 'champ' => 'lot', 'message' => 'Le lot doit être un entier à partir de 1.'];
                }
            }
        }

        $brut = $request->query('taille');
        if ($brut !== null && $brut !== '') {
            if (is_string($brut) && preg_match('/^[0-9]{1,9}$/', $brut) === 1 && (int) $brut >= 1 && (int) $brut <= 50) {
                $taille = (int) $brut;
            } else {
                $erreurs[] = ['code' => 'ERR_INVALID_PARAMETER', 'champ' => 'taille', 'message' => 'La taille doit être comprise entre 1 et 50.'];
            }
        }

        if ($erreurs !== []) {
            throw new ErreurApi(422, $erreurs);
        }

        return ['lot' => $lot, 'taille' => $taille];
    }
}
