<?php

namespace App\Models;

use Database\Factories\CritiqueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['note', 'commentaire', 'user_id'])]
class Critique extends Model
{
    /** @use HasFactory<CritiqueFactory> */
    use HasFactory;

    /** @return BelongsTo<Film, $this> */
    public function film(): BelongsTo
    {
        return $this->belongsTo(Film::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}