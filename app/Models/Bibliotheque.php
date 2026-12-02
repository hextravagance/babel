<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 *  Une bibliothèque du réseau (annuaire local), hors la nôtre qui vient de la configuration.
 *
 * @property int $id
 * @property string $identifiant
 * @property string $nom
 * @property string $description
 * @property string|null $url
 * @property string|null $application_web
 * @property string|null $empreinte_cle
 * @property string $etat
 * @property int $echecs
 * @property CarbonImmutable|null $dernier_contact_le
 * @property CarbonImmutable|null $cle_changee_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['identifiant', 'nom', 'description', 'url', 'application_web', 'empreinte_cle', 'etat', 'echecs', 'dernier_contact_le', 'cle_changee_le'])]
class Bibliotheque extends Model
{
    protected $table = 'bibliotheques';

    protected function casts(): array
    {
        return ['dernier_contact_le' => 'datetime', 'cle_changee_le' => 'datetime'];
    }
}
