<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une page rangée dans une collection, à sa position (règle 8).
 *
 * @property int $id
 * @property int $collection_id
 * @property int $position
 * @property int $adresse_id
 * @property bool $a_convertir
 * @property-read Adresse $adresse
 */
#[Fillable(['collection_id', 'position', 'adresse_id', 'a_convertir'])]
class CollectionPage extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $with = ['adresse'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }
}
