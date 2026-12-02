<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'bibliotheque', 'adresse', 'contenu', 'est_publique', 'masquee', 'a_convertir'])]
class Annotation extends Model
{
    protected function casts(): array
    {
        return ['est_publique' => 'boolean', 'masquee' => 'boolean', 'a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
