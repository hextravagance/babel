<?php

namespace App\Services\Babel;

use App\Exceptions\ErreurApi;
use App\Models\Adresse;
use App\Models\TexteBanni;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Support\Collection;

/**
 * Règle 18 : marque les adresses enregistrées dont la page contient un texte banni appliqué
 * (`adresses.texte_banni_id`). On ne peut pas trouver toutes les pages qui contiennent un texte : on
 * vérifie celles que quelqu'un a désignées. Rien n'est supprimé, la page reste lisible ; ce qui est
 * publié vers elle n'est plus montré au public.
 *
 * - Une adresse est vérifiée dès qu'elle est enregistrée (étape 3 : quand quelqu'un publie).
 * - Un bannissement appliqué ou levé revérifie tout de suite les adresses d'ici, lues avec le
 *   moteur en quelques millisecondes, et met celles d'ailleurs en attente (étapes 1, 2 et 5).
 * - La tâche de fond `babel:marquer` relit chez leur pair les adresses en attente ; un pair qui ne
 *   répond pas sera revu au passage suivant (étape 2).
 * - Un lien court vers un livre fait vérifier ses 410 pages ; c'est l'adresse du livre qui est marquée (étape 4).
 */
final class MarquageTextesBannis
{
    public function __construct(private readonly Moteur $moteur, private readonly PairClient $pairs) {}

    /**
     * Vérifie une adresse contre les textes bannis appliqués et pose (ou retire) sa marque.
     *
     * @param  Collection<int, TexteBanni>|null  $textes  les textes appliqués, pour ne pas les relire à chaque adresse
     * @return bool faux si la page n'a pas pu être lue : l'adresse reste en attente
     */
    public function verifier(Adresse $adresse, ?Collection $textes = null): bool
    {
        $textes ??= $this->textesAppliques();

        if ($textes->isEmpty()) {
            $adresse->forceFill(['texte_banni_id' => null, 'verifiee_le' => now()])->saveQuietly();

            return true;
        }

        $pages = $this->lire($adresse);
        if ($pages === null) {
            return false;
        }

        $banni = $textes->first(function (TexteBanni $texte) use ($pages): bool {
            foreach ($pages as $page) {
                if (str_contains($page, $texte->texte)) {
                    return true;
                }
            }

            return false;
        });

        $adresse->forceFill(['texte_banni_id' => $banni?->id, 'verifiee_le' => now()])->saveQuietly();

        return true;
    }

    /** Après qu'un texte a été appliqué ou levé : les adresses d'ici tout de suite, celles d'ailleurs en attente. */
    public function apresChangement(): void
    {
        Adresse::query()->whereHas('bibliotheque', fn ($q) => $q->where('est_locale', false))->update(['verifiee_le' => null]);

        $textes = $this->textesAppliques();
        Adresse::query()->whereHas('bibliotheque', fn ($q) => $q->where('est_locale', true))
            ->lazyById()
            ->each(fn (Adresse $adresse) => $this->verifier($adresse, $textes));
    }

    /**
     * La tâche de fond : les adresses pas encore vérifiées, lues chez leur bibliothèque.
     *
     * @return array{verifiees: int, en_attente: int}
     */
    public function verifierEnAttente(): array
    {
        $textes = $this->textesAppliques();
        $bilan = ['verifiees' => 0, 'en_attente' => 0];

        Adresse::query()->whereNull('verifiee_le')->lazyById()->each(function (Adresse $adresse) use ($textes, &$bilan) {
            $bilan[$this->verifier($adresse, $textes) ? 'verifiees' : 'en_attente']++;
        });

        return $bilan;
    }

    /** @return Collection<int, TexteBanni> du plus ancien au plus récent : le premier trouvé suffit */
    private function textesAppliques(): Collection
    {
        return TexteBanni::query()->appliques()->orderBy('id')->get(['id', 'texte']);
    }

    /**
     * Le texte de la page, ou des 410 pages d'un livre. Null si la bibliothèque ne répond pas.
     *
     * @return list<string>|null
     */
    private function lire(Adresse $adresse): ?array
    {
        $ecritures = $adresse->page === null
            ? array_map(fn (int $p): string => $adresse->ecriture().':'.$p, range(1, Moteur::PAGES))
            : [$adresse->ecriture()];

        if ($adresse->estLocale()) {
            try {
                return array_map(fn (string $e): string => $this->moteur->lire($e), $ecritures);
            } catch (ErreurMoteur) {
                return [];
            }
        }

        $pair = $adresse->bibliotheque;
        if (blank($pair->url)) {
            return null; // pas encore dans l'annuaire : on ne sait pas où la lire
        }

        try {
            return array_values(array_filter($this->pairs->lire($pair, $ecritures), 'is_string'));
        } catch (ErreurApi) {
            return null;
        }
    }
}
