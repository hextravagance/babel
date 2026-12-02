<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $collection_id
 * @property int $position
 * @property string $bibliotheque
 * @property string $adresse
 * @property bool $a_convertir
 */
#[Fillable(['collection_id', 'position', 'bibliotheque', 'adresse', 'a_convertir'])]
class CollectionPage extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }
}
