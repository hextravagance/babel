<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'cible_type', 'cible_id', 'motif', 'statut'])]
class Signalement extends Model
{
    protected $table = 'signalements';
}
