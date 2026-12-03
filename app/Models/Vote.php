<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Le vote (+1 ou -1) d'un membre pour une page d'ici ou d'ailleurs, un seul par page (règle 10).
 *
 * @property int $id
 * @property int $user_id
 * @property int $adresse_id
 * @property int $valeur
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Adresse $adresse
 */
#[Fillable(['user_id', 'adresse_id', 'valeur'])]
class Vote extends Model
{
    /** @var list<string> */
    protected $with = ['adresse'];

    protected function casts(): array
    {
        return ['valeur' => 'integer'];
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }
}
