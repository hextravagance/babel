<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;

/**
 * Cherche nos textes bannis appliqués dans des pages qu'on vient de lire, sans rien enregistrer.
 *
 * Les adresses enregistrées chez nous portent leur marque (`Adresse::estMarquee`, règle 18). Ce filtre
 * sert à ce qui n'est pas enregistré : la page qu'on affiche, et les collections ou pages populaires
 * d'une autre bibliothèque, lues chez elle avant d'être montrées (étape 6 de la règle 18).
 */
final class FiltreTextesBannis
{
    public function __construct(private readonly Moteur $moteur, private readonly PairClient $pairs) {}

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
            foreach ($this->lire((string) $identifiant, array_values(array_unique($adresses))) as $adresse => $texte) {
                if ($texte !== null && $this->texteMarque($texte)) {
                    $marquees[$identifiant."\0".$adresse] = true;
                }
            }
        }

        return array_values(array_filter($pages, fn (array $p): bool => ! isset($marquees[$p['bibliotheque']."\0".$p['adresse']])));
    }

    /**
     * @param  list<string>  $adresses
     * @return array<string, string|null> adresse => texte
     */
    private function lire(string $identifiant, array $adresses): array
    {
        if ($identifiant === config('bibliotheque.identifiant')) {
            $textes = [];
            foreach ($adresses as $adresse) {
                try {
                    $textes[$adresse] = $this->moteur->lire($adresse);
                } catch (ErreurMoteur) {
                    $textes[$adresse] = null;
                }
            }

            return $textes;
        }

        $pair = Bibliotheque::query()->pairs()->where('identifiant', $identifiant)->first();

        return $pair === null ? [] : $this->pairs->lire($pair, $adresses);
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
