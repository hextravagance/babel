<?php

namespace App\Models;

use App\Services\Babel\MarquageTextesBannis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Une adresse enregistrée, d'ici ou d'une autre bibliothèque (MLD, table ADRESSE). Elle n'est
 * enregistrée qu'une fois : marque-pages, collections, annotations, votes et liens courts pointent
 * tous vers elle (règle 2). Aucune page n'est stockée : le moteur recalcule le texte (règle 1).
 *
 * @property int $id
 * @property int $bibliotheque_id
 * @property string $hexagone
 * @property int $mur
 * @property int $etagere
 * @property int $volume
 * @property int|null $page nulle pour un livre entier (règle 4)
 * @property string $empreinte SHA-256 de l'adresse écrite
 * @property string $empreinte_livre SHA-256 de l'adresse du livre
 * @property int|null $texte_banni_id le premier texte banni appliqué trouvé dans la page (règle 18)
 * @property CarbonImmutable|null $verifiee_le
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Bibliotheque $bibliotheque
 */
#[Fillable(['bibliotheque_id', 'hexagone', 'mur', 'etagere', 'volume', 'page', 'empreinte', 'empreinte_livre', 'texte_banni_id', 'verifiee_le'])]
class Adresse extends Model
{
    private const FORME = '/^([0-9a-z]+)-w(\d+)-s(\d+)-v(\d+)(?::(\d+))?$/';

    protected $table = 'adresses';

    /** @var list<string> */
    protected $with = ['bibliotheque'];

    protected function casts(): array
    {
        return [
            'mur' => 'integer',
            'etagere' => 'integer',
            'volume' => 'integer',
            'page' => 'integer',
            'verifiee_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Règle 18, étape 3 : ce qui est publié vers une nouvelle adresse est vérifié tout de suite.
        static::created(fn (Adresse $adresse) => app(MarquageTextesBannis::class)->verifier($adresse));
    }

    /** @return BelongsTo<Bibliotheque, $this> */
    public function bibliotheque(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class);
    }

    /** @return BelongsTo<TexteBanni, $this> */
    public function texteBanni(): BelongsTo
    {
        return $this->belongsTo(TexteBanni::class);
    }

    /** @return HasMany<LienCourt, $this> */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class);
    }

    /** @return HasMany<CollectionPage, $this> */
    public function collectionPages(): HasMany
    {
        return $this->hasMany(CollectionPage::class);
    }

    /** L'adresse écrite sous sa forme valide, la seule (F5) : `<hexagone>-w<mur>-s<étagère>-v<volume>[:<page>]`. */
    public function ecriture(): string
    {
        $livre = "{$this->hexagone}-w{$this->mur}-s{$this->etagere}-v{$this->volume}";

        return $this->page === null ? $livre : $livre.':'.$this->page;
    }

    public function identifiantBibliotheque(): string
    {
        return $this->bibliotheque->identifiant;
    }

    public function estLocale(): bool
    {
        return $this->bibliotheque->est_locale;
    }

    /** La page (ou une page du livre) contient un texte banni appliqué : ce qui est publié vers elle se cache. */
    public function estMarquee(): bool
    {
        return $this->texte_banni_id !== null;
    }

    public static function empreinteDe(string $ecriture): string
    {
        return hash('sha256', $ecriture);
    }

    /** L'adresse enregistrée, sans en créer : null si personne ne l'a encore désignée. */
    public static function trouver(string $bibliotheque, string $ecriture): ?self
    {
        return static::query()
            ->whereHas('bibliotheque', fn ($q) => $q->where('identifiant', $bibliotheque))
            ->where('empreinte', self::empreinteDe($ecriture))
            ->first();
    }

    /**
     * L'adresse enregistrée, créée au besoin. L'écriture doit avoir été validée (F5) : on ne corrige rien.
     * Une bibliothèque inconnue (import) est retenue par son identifiant, en attendant l'annuaire.
     */
    public static function enregistrer(string $bibliotheque, string $ecriture): self
    {
        if (preg_match(self::FORME, $ecriture, $m) !== 1) {
            throw new InvalidArgumentException("Adresse mal écrite : {$ecriture}");
        }

        $livre = "{$m[1]}-w{$m[2]}-s{$m[3]}-v{$m[4]}";

        return static::query()->firstOrCreate(
            ['bibliotheque_id' => Bibliotheque::parIdentifiant($bibliotheque)->id, 'empreinte' => self::empreinteDe($ecriture)],
            [
                'hexagone' => $m[1],
                'mur' => (int) $m[2],
                'etagere' => (int) $m[3],
                'volume' => (int) $m[4],
                'page' => isset($m[5]) ? (int) $m[5] : null,
                'empreinte_livre' => self::empreinteDe($livre),
            ],
        );
    }
}
