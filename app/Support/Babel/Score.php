<?php

namespace App\Support\Babel;

use App\Models\MarquePage;
use App\Models\Vote;

/** Le score d'une page : somme des votes (+1 / -1) et nombre de marque-pages de nos membres. */
final class Score
{
    public static function de(string $bibliotheque, string $adresse): int
    {
        $votes = (int) Vote::query()->where('bibliotheque', $bibliotheque)->where('adresse', $adresse)->sum('valeur');
        $marques = MarquePage::query()->where('bibliotheque', $bibliotheque)->where('adresse', $adresse)->count();

        return $votes + $marques;
    }
}
