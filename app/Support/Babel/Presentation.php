<?php

namespace App\Support\Babel;

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Signalement;
use App\Models\User;
use App\Models\Vote;
use Carbon\CarbonImmutable;

/** La forme JSON exacte des ressources du contrat (noms de champs, identifiants en chaîne). */
final class Presentation
{
    public static function date(?\DateTimeInterface $date): ?string
    {
        return $date === null ? null : CarbonImmutable::instance($date)->toIso8601String();
    }

    /** @return array<string, mixed> */
    public static function utilisateur(User $u): array
    {
        return [
            'id' => (string) $u->id,
            'pseudo' => $u->name,
            'email' => $u->email,
            'role' => $u->isAdmin() ? 'admin' : 'membre',
            'cree_le' => self::date($u->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function marquePage(MarquePage $m): array
    {
        return [
            'id' => (string) $m->id,
            'bibliotheque' => $m->adresse->identifiantBibliotheque(),
            'adresse' => $m->adresse->ecriture(),
            'titre' => $m->titre,
            'a_convertir' => $m->a_convertir,
            'cree_le' => self::date($m->created_at),
        ];
    }

    /**
     * `$lecteur` : le membre qui consulte, pour est_a_moi. L'annotation doit avoir sa relation user chargée.
     * `$pageMarquee` : déjà connu quand on vient de lire la page ; sinon, la marque de son adresse (règle 18).
     *
     * @return array<string, mixed>
     */
    public static function annotation(Annotation $a, ?User $lecteur, ?bool $pageMarquee = null): array
    {
        return [
            'id' => (string) $a->id,
            'bibliotheque' => $a->adresse->identifiantBibliotheque(),
            'adresse' => $a->adresse->ecriture(),
            'contenu' => $a->contenu,
            'est_publique' => $a->est_publique,
            'masquee' => $a->estMasquee() || ($pageMarquee ?? $a->adresse->estMarquee()),
            'a_convertir' => $a->a_convertir,
            'auteur' => ['pseudo' => $a->user->name],
            'est_a_moi' => $lecteur !== null && $lecteur->id === $a->user_id,
            'cree_le' => self::date($a->created_at),
            'maj_le' => self::date($a->updated_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function maCollection(Collection $c, bool $avecPages = true): array
    {
        $pages = $c->pages;
        $vue = [
            'id' => (string) $c->id,
            'nom' => $c->nom,
            'description' => (string) $c->description,
            'est_publique' => $c->publique,
            'masquee' => $c->estMasquee(),
            'nombre_pages' => $pages->count(),
            'cree_le' => self::date($c->created_at),
            'maj_le' => self::date($c->updated_at),
        ];

        if ($avecPages) {
            $vue['pages'] = $pages->map(fn (CollectionPage $p): array => [
                'position' => $p->position,
                'bibliotheque' => $p->adresse->identifiantBibliotheque(),
                'adresse' => $p->adresse->ecriture(),
                'masquee' => $p->adresse->estMarquee(),
                'a_convertir' => $p->a_convertir,
            ])->values()->all();
        }

        return $vue;
    }

    /** La cible d'un lien court, dans la forme de CibleLienCourt. */
    /** @return array<string, mixed> */
    public static function cibleLien(LienCourt $l): array
    {
        if ($l->adresse === null) {
            return ['type' => 'collection', 'id' => (string) $l->collection_id];
        }

        return ['type' => 'adresse', 'bibliotheque' => $l->adresse->identifiantBibliotheque(), 'adresse' => $l->adresse->ecriture(), 'niveau' => $l->niveau()];
    }

    /** @return array<string, mixed> */
    public static function lienCourt(LienCourt $l): array
    {
        return [
            'slug' => $l->slug,
            'cible' => self::cibleLien($l),
            'passage' => $l->passage,
            'visites' => (int) $l->visites,
            'expire_le' => self::date($l->expire_le),
            'cree_le' => self::date($l->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function signalement(Signalement $s): array
    {
        return [
            'id' => (string) $s->id,
            'cible' => ['type' => $s->type(), 'id' => $s->cibleId()],
            'motif' => $s->motif,
            'statut' => $s->statut,
            'cree_le' => self::date($s->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function recherche(Recherche $r): array
    {
        return [
            'id' => (string) $r->id,
            'texte' => $r->texte,
            'mode' => $r->mode,
            'portee' => $r->portee,
            'cree_le' => self::date($r->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function vote(Vote $v): array
    {
        return [
            'bibliotheque' => $v->adresse->identifiantBibliotheque(),
            'adresse' => $v->adresse->ecriture(),
            'valeur' => (int) $v->valeur,
            'cree_le' => self::date($v->created_at),
        ];
    }
}
