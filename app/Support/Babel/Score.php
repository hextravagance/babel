<?php

namespace App\Support\Babel;

use App\Models\Adresse;
use App\Models\MarquePage;
use App\Models\Vote;

/**
 * Le score d'une page : somme des votes (+1 / -1) et nombre de marque-pages de nos membres. Un total
 * anonyme, calculé à la demande, jamais stocké (règle 10).
 */
final class Score
{
    public static function de(?Adresse $adresse): int
    {
        if ($adresse === null) {
            return 0; // personne ne l'a encore désignée
        }

        return (int) Vote::query()->where('adresse_id', $adresse->id)->sum('valeur')
            + MarquePage::query()->where('adresse_id', $adresse->id)->count();
    }
}
