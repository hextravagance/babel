<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Un texte banni, déjà normalisé. L'empreinte est son SHA-256 (hash('sha256', $texte)).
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

    /** Ce que le réseau a le droit de relever : nos propres bannissements appliqués, jamais ceux d'un pair. */
    public function scopePublicsPourLeReseau(Builder $query): void
    {
        $query->where('statut', 'applique')->where('origine', 'local');
    }
}
