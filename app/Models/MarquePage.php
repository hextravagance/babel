<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un marque-page, privé, une fois par page et par membre (règle 7).
 *
 * @property int $id
 * @property int $user_id
 * @property int $adresse_id
 * @property string|null $titre
 * @property bool $a_convertir
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Adresse $adresse
 */
#[Fillable(['user_id', 'adresse_id', 'titre', 'a_convertir'])]
class MarquePage extends Model
{
    protected $table = 'marque_pages';

    /** @var list<string> */
    protected $with = ['adresse'];

    protected function casts(): array
    {
        return ['a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }
}
