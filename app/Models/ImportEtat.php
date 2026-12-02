<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'derniere_tentative_le'])]
class ImportEtat extends Model
{
    protected $table = 'imports';

    protected function casts(): array
    {
        return ['derniere_tentative_le' => 'datetime'];
    }
}
