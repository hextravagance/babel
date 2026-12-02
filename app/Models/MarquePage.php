<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'bibliotheque', 'adresse', 'titre', 'a_convertir'])]
class MarquePage extends Model
{
    protected $table = 'marque_pages';

    protected function casts(): array
    {
        return ['a_convertir' => 'boolean'];
    }
}
