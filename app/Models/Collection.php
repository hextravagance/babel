<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une collection de pages d'un membre. Seules les collections publiques et non masquées
 * sont visibles par le réseau.
 *
 * @property int $id
 * @property int $user_id
 * @property string $nom
 * @property string $description
 * @property bool $publique
 * @property CarbonImmutable|null $masque_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, CollectionPage> $pages
 */
#[Fillable(['user_id', 'nom', 'description', 'publique'])]
class Collection extends Model
{
    protected function casts(): array
    {
        return ['publique' => 'boolean', 'masque_le' => 'datetime'];
    }

    /** @param Builder<Collection> $query */
    public function scopeVisibleDuReseau(Builder $query): void
    {
        $query->where('publique', true)->whereNull('masque_le');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CollectionPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(CollectionPage::class)->orderBy('position');
    }

    public function estMasquee(): bool
    {
        return $this->masque_le !== null;
    }
}
