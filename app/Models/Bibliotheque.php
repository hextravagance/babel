<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Une bibliothèque du réseau (annuaire local), hors la nôtre qui vient de la configuration. */
#[Fillable(['identifiant', 'nom', 'description', 'url', 'application_web', 'empreinte_cle', 'etat', 'echecs', 'dernier_contact_le', 'cle_changee_le'])]
class Bibliotheque extends Model
{
    protected $table = 'bibliotheques';

    protected function casts(): array
    {
        return ['dernier_contact_le' => 'datetime', 'cle_changee_le' => 'datetime'];
    }
}
