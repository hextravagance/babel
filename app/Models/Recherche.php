<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Une recherche de l'historique d'un membre. L'adresse trouvée n'est pas gardée (règle 12). */
#[Fillable(['user_id', 'texte', 'mode', 'portee'])]
class Recherche extends Model
{
    protected $table = 'recherches';
}
