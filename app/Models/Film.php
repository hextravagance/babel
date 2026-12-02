<?php

namespace App\Models;

use Database\Factories\FilmFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['titre', 'slug', 'synopsis', 'annee', 'duree', 'affiche', 'publie'])]
#[RouteKey('slug')]
class Film extends Model
{
    /** @use HasFactory<FilmFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // Juste avant chaque INSERT, on fabrique le slug à partir du titre s'il manque
        static::creating(function (Film $film) {
            $film->slug ??= Str::slug($film->titre);
        });
    }

    protected function casts(): array
    {
        return [
            'publie' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Genre, $this> */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class);
    }

    /** @return HasMany<Critique, $this> */
    public function critiques(): HasMany
    {
        return $this->hasMany(Critique::class);
    }
}