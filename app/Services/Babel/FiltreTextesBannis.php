<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;

/**
 * Repère les pages « marquées » par un texte banni appliqué (les nôtres comme ceux relevés
 * chez un pair). Une page marquée n'apparaît ni dans une collection ni dans les pages
 * populaires. La lecture directe d'une page, elle, n'est jamais masquée.
 *
 * Une page de cette bibliothèque se lit avec le moteur ; une page d'ailleurs se lit chez son
 * pair (POST /lectures) quand la vérification est demandée (`filtrerPages`).
 */
final class FiltreTextesBannis
{
    public function __construct(private readonly Moteur $moteur, private readonly PairClient $pairs) {}

    /** Une page d'ici contient-elle un texte banni appliqué ? Les pages d'ailleurs ne se vérifient pas ici. */
    public function estMarquee(string $bibliotheque, string $adresse): bool
    {
        if ($bibliotheque !== config('bibliotheque.identifiant') || $this->textesAppliques() === []) {
            return false;
        }

        try {
            return $this->texteMarque($this->moteur->lire($adresse));
        } catch (ErreurMoteur) {
            return false;
        }
    }

    /** Le texte d'une page contient-il un texte banni appliqué ? */
    public function texteMarque(string $page): bool
    {
        foreach ($this->textesAppliques() as $texte) {
            if (str_contains($page, $texte)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retire les pages marquées, y compris celles d'une autre bibliothèque (lues chez elle).
     * Sans texte banni appliqué, aucune lecture n'est faite.
     *
     * @param  list<array{bibliotheque: string, adresse: string}>  $pages
     * @return list<array{bibliotheque: string, adresse: string}> les pages gardées (clés d'origine perdues, ordre gardé)
     */
    public function filtrerPages(array $pages): array
    {
        if ($this->textesAppliques() === []) {
            return $pages;
        }

        $parBibliotheque = [];
        foreach ($pages as $page) {
            $parBibliotheque[$page['bibliotheque']][] = $page['adresse'];
        }

        $marquees = [];
        foreach ($parBibliotheque as $identifiant => $adresses) {
            if ($identifiant === config('bibliotheque.identifiant')) {
                foreach ($adresses as $adresse) {
                    if ($this->estMarquee($identifiant, $adresse)) {
                        $marquees[$identifiant."\0".$adresse] = true;
                    }
                }

                continue;
            }

            $pair = Bibliotheque::query()->where('identifiant', $identifiant)->first();
            if ($pair === null) {
                continue;
            }
            foreach ($this->pairs->lire($pair, array_values(array_unique($adresses))) as $adresse => $texte) {
                if ($texte !== null && $this->texteMarque($texte)) {
                    $marquees[$identifiant."\0".$adresse] = true;
                }
            }
        }

        return array_values(array_filter($pages, fn (array $p): bool => ! isset($marquees[$p['bibliotheque']."\0".$p['adresse']])));
    }

    /** @return list<string> */
    private function textesAppliques(): array
    {
        // Gardé pour la requête en cours seulement : les contrôleurs, et ce filtre avec eux, peuvent vivre plus longtemps.
        $attributs = request()->attributes;
        if (! $attributs->has('babel.textes_bannis')) {
            $attributs->set('babel.textes_bannis', TexteBanni::query()->appliques()->pluck('texte')->all());
        }

        return $attributs->get('babel.textes_bannis');
    }
}
