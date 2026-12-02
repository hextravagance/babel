<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 *  Une recherche de l'historique d'un membre. L'adresse trouvée n'est pas gardée (règle 12).
 *
 * @property int $id
 * @property int $user_id
 * @property string $texte
 * @property string $mode
 * @property string $portee
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'texte', 'mode', 'portee'])]
class Recherche extends Model
{
    protected $table = 'recherches';
}
