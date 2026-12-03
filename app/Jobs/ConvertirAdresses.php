<?php

namespace App\Jobs;

use App\Exceptions\ErreurApi;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\ImportEtat;
use App\Models\MarquePage;
use App\Services\Babel\PairClient;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * M12 : convertit en tâche de fond les adresses importées qui désignent une autre bibliothèque.
 * La page est lue chez son origine, puis retrouvée ici avec `chercher` en mode `page`. Tant qu'une
 * adresse n'est pas convertie, elle garde sa bibliothèque d'origine et `a_convertir` vaut vrai (règle 20).
 */
class ConvertirAdresses
{
    use Dispatchable;

    public function __construct(public readonly int $userId) {}

    public function handle(PairClient $pairs, Moteur $moteur): void
    {
        $local = (string) config('bibliotheque.identifiant');

        $elements = collect()
            ->merge(MarquePage::query()->where('user_id', $this->userId)->where('a_convertir', true)->get())
            ->merge(Annotation::query()->where('user_id', $this->userId)->where('a_convertir', true)->get())
            ->merge(CollectionPage::query()->where('a_convertir', true)
                ->whereIn('collection_id', Collection::query()->where('user_id', $this->userId)->select('id'))->get());

        foreach ($elements->groupBy(fn (MarquePage|Annotation|CollectionPage $e): int => $e->adresse->bibliotheque_id) as $groupe) {
            $pair = $groupe->first()->adresse->bibliotheque;
            if ($pair->url === null) {
                continue; // inconnue de l'annuaire : l'adresse reste à convertir
            }

            try {
                $ecritures = array_values(array_unique($groupe->map(fn (MarquePage|Annotation|CollectionPage $e): string => $e->adresse->ecriture())->all()));
                $textes = $pairs->lire($pair, $ecritures);
            } catch (ErreurApi) {
                continue; // pair injoignable ou occupé : une prochaine tentative
            }

            foreach ($groupe as $element) {
                $texte = $textes[$element->adresse->ecriture()] ?? null;
                if ($texte === null) {
                    continue;
                }
                try {
                    $ici = Adresse::enregistrer($local, $moteur->chercher($texte, 'page'));
                } catch (ErreurMoteur) {
                    continue;
                }

                if ($element instanceof MarquePage
                    && MarquePage::query()->where('user_id', $this->userId)->where('adresse_id', $ici->id)->where('id', '!=', $element->id)->exists()) {
                    $element->delete(); // le marque-page existe déjà ici : fusion (règle 20)

                    continue;
                }

                $element->forceFill(['adresse_id' => $ici->id, 'a_convertir' => false])->save();
            }
        }

        ImportEtat::query()->updateOrCreate(['user_id' => $this->userId], ['derniere_tentative_le' => now()]);
    }
}
