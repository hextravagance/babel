<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un lien court, vers exactement une cible : une adresse (page ou livre) ou une collection (règle 11).
 * Le type et le niveau se déduisent de la cible : rien n'est stocké en double.
 *
 * @property int $id
 * @property string $slug
 * @property int|null $user_id
 * @property int|null $adresse_id
 * @property int|null $collection_id
 * @property string|null $passage
 * @property int $visites
 * @property CarbonImmutable|null $expire_le
 * @property CarbonImmutable|null $masque_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Adresse|null $adresse
 */
#[Fillable(['slug', 'user_id', 'adresse_id', 'collection_id', 'passage', 'visites', 'expire_le'])]
class LienCourt extends Model
{
    protected $table = 'liens_courts';

    /** @var list<string> */
    protected $with = ['adresse'];

    protected function casts(): array
    {
        return ['expire_le' => 'datetime', 'masque_le' => 'datetime'];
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

    /** 'collection' ou 'adresse' */
    public function type(): string
    {
        return $this->collection_id !== null ? 'collection' : 'adresse';
    }

    /** 'page' ou 'livre' pour un lien vers une adresse ; null vers une collection. */
    public function niveau(): ?string
    {
        if ($this->adresse === null) {
            return null;
        }

        return $this->adresse->page === null ? 'livre' : 'page';
    }

    public function estExpire(): bool
    {
        return $this->expire_le !== null && $this->expire_le->isPast();
    }

    public function estMasque(): bool
    {
        return $this->masque_le !== null;
    }
}
