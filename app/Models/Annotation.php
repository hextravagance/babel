<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $bibliotheque
 * @property string $adresse
 * @property string $contenu
 * @property bool $est_publique
 * @property bool $masquee
 * @property bool $a_convertir
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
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
