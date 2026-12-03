<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ce qu'un membre écrit sur une page, en public ou en privé (règle 9).
 *
 * @property int $id
 * @property int $user_id
 * @property int $adresse_id
 * @property string $contenu
 * @property bool $est_publique
 * @property CarbonImmutable|null $masque_le
 * @property bool $a_convertir
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Adresse $adresse
 */
#[Fillable(['user_id', 'adresse_id', 'contenu', 'est_publique', 'a_convertir'])]
class Annotation extends Model
{
    /** @var list<string> */
    protected $with = ['adresse'];

    protected function casts(): array
    {
        return ['est_publique' => 'boolean', 'masque_le' => 'datetime', 'a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }

    /** Masquée par l'administrateur (A4) ; une page marquée par un texte banni se vérifie à part. */
    public function estMasquee(): bool
    {
        return $this->masque_le !== null;
    }
}
