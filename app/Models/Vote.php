<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Le vote (+1 ou -1) d'un membre pour une page d'ici ou d'ailleurs. */
#[Fillable(['user_id', 'bibliotheque', 'adresse', 'valeur'])]
class Vote extends Model
{
}