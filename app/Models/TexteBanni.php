<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un texte banni, déjà normalisé. L'empreinte est son SHA-256 (hash('sha256', $texte)).
 *
 * @property int $id
 * @property string $texte
 * @property string $empreinte
 * @property string|null $motif
 * @property string $origine
 * @property string $statut
 * @property CarbonImmutable $banni_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['texte', 'empreinte', 'motif', 'origine', 'statut', 'banni_le'])]
class TexteBanni extends Model
{
    protected $table = 'textes_bannis';

    protected function casts(): array
    {
        return ['banni_le' => 'datetime'];
    }

    /** Crée un texte banni en calculant l'empreinte à partir du texte normalisé. */
    public static function bannir(string $texteNormalise, ?string $motif = null, string $origine = 'local', string $statut = 'applique'): self
    {
        return static::create([
            'texte' => $texteNormalise,
            'empreinte' => hash('sha256', $texteNormalise),
            'motif' => $motif,
            'origine' => $origine,
            'statut' => $statut,
            'banni_le' => now(),
        ]);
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
        $query->where('statut', 'applique')->where('origine', 'local');
    }
}
