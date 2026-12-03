<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Le signalement d'un contenu publié (V17) : exactement une annotation, une collection ou un lien
 * court, par une vraie clé étrangère (règle 13). Une page ne se signale jamais.
 *
 * @property int $id
 * @property int|null $annotation_id
 * @property int|null $collection_id
 * @property int|null $lien_court_id
 * @property int|null $user_id l'auteur ; nul pour un visiteur
 * @property string $motif
 * @property string $statut en_attente | traite | rejete
 * @property int|null $traite_par_id
 * @property CarbonImmutable|null $traite_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read User|null $traitePar
 * @property-read Annotation|null $annotation
 * @property-read Collection|null $collection
 * @property-read LienCourt|null $lienCourt
 */
#[Fillable(['annotation_id', 'collection_id', 'lien_court_id', 'user_id', 'motif', 'statut'])]
class Signalement extends Model
{
    public const TYPES = ['annotation' => 'annotation_id', 'collection' => 'collection_id', 'lien_court' => 'lien_court_id'];

    protected $table = 'signalements';

    protected function casts(): array
    {
        return ['traite_le' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function traitePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par_id');
    }

    /** @return BelongsTo<Annotation, $this> */
    public function annotation(): BelongsTo
    {
        return $this->belongsTo(Annotation::class);
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** @return BelongsTo<LienCourt, $this> */
    public function lienCourt(): BelongsTo
    {
        return $this->belongsTo(LienCourt::class);
    }

    /** 'annotation', 'collection' ou 'lien_court' */
    public function type(): string
    {
        return match (true) {
            $this->annotation_id !== null => 'annotation',
            $this->collection_id !== null => 'collection',
            default => 'lien_court',
        };
    }

    /** Le contenu signalé. Les clés étrangères garantissent qu'il existe. */
    public function cible(): Annotation|Collection|LienCourt|null
    {
        return match ($this->type()) {
            'annotation' => $this->annotation,
            'collection' => $this->collection,
            default => $this->lienCourt,
        };
    }

    /** L'identifiant de la cible dans le contrat : l'id de l'annotation ou de la collection, le slug du lien court. */
    public function cibleId(): string
    {
        return match ($this->type()) {
            'annotation' => (string) $this->annotation_id,
            'collection' => (string) $this->collection_id,
            default => (string) $this->lienCourt?->slug,
        };
    }
}
