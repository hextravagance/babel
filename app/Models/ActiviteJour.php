<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * L'activité d'une journée (A11) : des compteurs, pas une ligne par page lue (règle 21). Ni qui a lu,
 * ni ce qui a été cherché : aucune donnée personnelle.
 *
 * @property string $jour
 * @property int $pages_lues
 * @property int $recherches
 */
#[Fillable(['jour', 'pages_lues', 'recherches'])]
class ActiviteJour extends Model
{
    protected $table = 'activite_jour';

    protected $primaryKey = 'jour';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * Ajoute au compteur du jour. La ligne du jour est créée à zéro si elle manque, puis incrémentée
     * par la base elle-même : deux requêtes simultanées ne perdent aucun compte.
     */
    public static function compter(string $compteur, int $nombre = 1): void
    {
        if (! in_array($compteur, ['pages_lues', 'recherches'], true)) {
            throw new InvalidArgumentException("Compteur inconnu : {$compteur}");
        }
        if ($nombre < 1) {
            return;
        }

        $jour = now()->toDateString();
        DB::table('activite_jour')->insertOrIgnore(['jour' => $jour, 'pages_lues' => 0, 'recherches' => 0]);
        DB::table('activite_jour')->where('jour', $jour)->increment($compteur, $nombre);
    }
}
