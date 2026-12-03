<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Le signalement d'un contenu publié : une annotation, une collection ou un lien court (V17).
 * `cible_id` est l'identifiant de l'annotation ou de la collection, ou le slug du lien court.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $cible_type
 * @property string $cible_id
 * @property string $motif
 * @property string $statut
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'cible_type', 'cible_id', 'motif', 'statut'])]
class Signalement extends Model
{
    protected $table = 'signalements';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Le contenu signalé, s'il existe encore. */
    public function cible(): Annotation|Collection|LienCourt|null
    {
        return match ($this->cible_type) {
            'annotation' => ctype_digit($this->cible_id) ? Annotation::query()->find($this->cible_id) : null,
            'collection' => ctype_digit($this->cible_id) ? Collection::query()->find($this->cible_id) : null,
            'lien_court' => LienCourt::query()->where('slug', $this->cible_id)->first(),
            default => null,
        };
    }
}
