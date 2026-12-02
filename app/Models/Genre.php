<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['nom', 'slug'])]
class Genre extends Model
{
    use HasFactory;

    /** @return BelongsToMany<Film, $this> */
    public function films(): BelongsToMany
    {
        return $this->belongsToMany(Film::class);
    }
}