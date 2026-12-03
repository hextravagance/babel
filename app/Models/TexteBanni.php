<?php

namespace App\Models;

use App\Services\Babel\MarquageTextesBannis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un texte banni, stocké en clair et déjà normalisé (règle 16). L'empreinte est son SHA-256.
 * Déclaré ici, il est appliqué tout de suite ; relevé chez un pair, il est proposé (règle 17).
 *
 * @property int $id
 * @property string $texte
 * @property string $empreinte
 * @property string|null $motif
 * @property int $origine_id
 * @property string $statut propose | applique | rejete
 * @property CarbonImmutable|null $decide_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Bibliotheque $origine
 */
#[Fillable(['texte', 'empreinte', 'motif', 'origine_id', 'statut', 'decide_le'])]
class TexteBanni extends Model
{
    protected $table = 'textes_bannis';

    protected function casts(): array
    {
        return ['decide_le' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Règle 18 : appliquer ou lever un bannissement remet à jour les marques des adresses.
        static::created(function (TexteBanni $texte) {
            if ($texte->statut === 'applique') {
                app(MarquageTextesBannis::class)->apresChangement();
            }
        });
        static::updated(function (TexteBanni $texte) {
            if ($texte->wasChanged('statut') && in_array('applique', [$texte->getOriginal('statut'), $texte->statut], true)) {
                app(MarquageTextesBannis::class)->apresChangement();
            }
        });
    }

    /**
     * Crée un texte banni en calculant l'empreinte à partir du texte normalisé. Sans origine, c'est
     * nous qui bannissons, et la décision est prise (appliqué) ; d'un pair, il attend la nôtre (proposé).
     */
    public static function bannir(string $texteNormalise, ?string $motif = null, ?Bibliotheque $origine = null, ?string $statut = null): self
    {
        $origine ??= Bibliotheque::locale();
        $statut ??= $origine->est_locale ? 'applique' : 'propose';

        return static::create([
            'texte' => $texteNormalise,
            'empreinte' => hash('sha256', $texteNormalise),
            'motif' => $motif,
            'origine_id' => $origine->id,
            'statut' => $statut,
            'decide_le' => $statut === 'propose' ? null : now(),
        ]);
    }

    /** @return BelongsTo<Bibliotheque, $this> */
    public function origine(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class, 'origine_id');
    }

    public function estDIci(): bool
    {
        return $this->origine->est_locale;
    }

    /** L'administrateur décide : appliquer ou lever (statut rejete). La date de décision change. */
    public function decider(string $statut): void
    {
        $this->forceFill(['statut' => $statut, 'decide_le' => now()])->save();
    }

    /** @param Builder<TexteBanni> $query */
    public function scopeAppliques(Builder $query): void
    {
        $query->where('statut', 'applique');
    }

    /**
     * Ce que le réseau a le droit de relever : nos propres bannissements appliqués, jamais ceux d'un pair.
     *
     * @param  Builder<TexteBanni>  $query
     */
    public function scopePublicsPourLeReseau(Builder $query): void
    {
        $query->where('statut', 'applique')->whereHas('origine', fn ($q) => $q->where('est_locale', true));
    }
}
