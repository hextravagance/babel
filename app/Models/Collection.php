<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une collection de pages d'un membre. Seules les collections publiques et non masquées
 * sont visibles par le réseau.
 */
#[Fillable(['user_id', 'nom', 'description', 'publique', 'masquee'])]
class Collection extends Model
{
    protected function casts(): array
    {
        return ['publique' => 'boolean', 'masquee' => 'boolean'];
    }

    /** @param Builder<Collection> $query */
    public function scopeVisibleDuReseau(Builder $query): void
    {
        $query->where('publique', true)->where('masquee', false);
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
}
