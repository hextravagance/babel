<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $slug
 * @property int|null $user_id
 * @property string $type
 * @property string|null $bibliotheque
 * @property string|null $adresse
 * @property string|null $niveau
 * @property int|null $collection_id
 * @property string|null $passage
 * @property int $visites
 * @property CarbonImmutable|null $expire_le
 * @property bool $masque
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['slug', 'user_id', 'type', 'bibliotheque', 'adresse', 'niveau', 'collection_id', 'passage', 'visites', 'expire_le', 'masque'])]
class LienCourt extends Model
{
    protected $table = 'liens_courts';

    protected function casts(): array
    {
        return ['expire_le' => 'datetime', 'masque' => 'boolean'];
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function estExpire(): bool
    {
        return $this->expire_le !== null && $this->expire_le->isPast();
    }
}
