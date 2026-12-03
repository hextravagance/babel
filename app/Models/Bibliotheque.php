<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une bibliothèque du réseau. La nôtre est une ligne comme les autres, avec `est_locale` (règle 5) :
 * une page d'ici et une page d'ailleurs se manipulent de la même façon.
 *
 * @property int $id
 * @property string $identifiant
 * @property string $nom
 * @property string $description
 * @property string|null $url
 * @property string|null $application_web
 * @property bool $est_locale
 * @property string $etat
 * @property int $echecs
 * @property CarbonImmutable|null $dernier_contact_le
 * @property string|null $empreinte_cle
 * @property CarbonImmutable|null $cle_changee_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['identifiant', 'nom', 'description', 'url', 'application_web', 'est_locale', 'etat', 'echecs', 'dernier_contact_le', 'empreinte_cle', 'cle_changee_le'])]
class Bibliotheque extends Model
{
    protected $table = 'bibliotheques';

    protected function casts(): array
    {
        return ['est_locale' => 'boolean', 'dernier_contact_le' => 'datetime', 'cle_changee_le' => 'datetime'];
    }

    /** @return HasMany<Adresse, $this> */
    public function adresses(): HasMany
    {
        return $this->hasMany(Adresse::class);
    }

    /** La clé du pair a changé depuis qu'on le connaît : ses adresses enregistrées ne désignent plus les mêmes textes. */
    public function cleAChange(): bool
    {
        return $this->cle_changee_le !== null;
    }

    /**
     * Les autres bibliothèques du réseau, jamais la nôtre.
     *
     * @param  Builder<Bibliotheque>  $query
     */
    public function scopePairs(Builder $query): void
    {
        $query->where('est_locale', false);
    }

    /** Notre ligne, créée au besoin. Son identifiant suit la configuration (BABEL_IDENTIFIANT). */
    public static function locale(): self
    {
        $identifiant = (string) config('bibliotheque.identifiant');
        $locale = static::query()->where('est_locale', true)->first();

        if ($locale === null) {
            return static::query()->create([
                'identifiant' => $identifiant,
                'nom' => (string) config('bibliotheque.nom'),
                'est_locale' => true,
                'etat' => 'en_ligne',
            ]);
        }

        if ($locale->identifiant !== $identifiant) {
            $locale->update(['identifiant' => $identifiant]);
        }

        return $locale;
    }

    /**
     * La bibliothèque qui porte cet identifiant. Inconnue (une adresse importée d'une bibliothèque que
     * l'annuaire ne nous a pas encore donnée), elle est retenue sans URL : l'annuaire la complétera.
     */
    public static function parIdentifiant(string $identifiant): self
    {
        if ($identifiant === config('bibliotheque.identifiant')) {
            return static::locale();
        }

        return static::query()->pairs()->firstOrCreate(['identifiant' => $identifiant], ['nom' => $identifiant]);
    }
}
