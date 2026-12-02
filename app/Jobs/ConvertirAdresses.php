<?php

namespace App\Jobs;

use App\Exceptions\ErreurApi;
use App\Models\Annotation;
use App\Models\Bibliotheque;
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
 * adresse n'est pas convertie, elle garde sa bibliothèque d'origine et `a_convertir` vaut vrai.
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

        foreach ($elements->groupBy('bibliotheque') as $identifiant => $groupe) {
            $pair = Bibliotheque::query()->where('identifiant', $identifiant)->first();
            if ($pair === null) {
                continue; // inconnue de l'annuaire : l'adresse reste à convertir
            }

            try {
                $adresses = array_values(array_unique($groupe->map(fn (MarquePage|Annotation|CollectionPage $e): string => $e->adresse)->all()));
                $textes = $pairs->lire($pair, $adresses);
            } catch (ErreurApi) {
                continue; // pair injoignable ou occupé : une prochaine tentative
            }

            foreach ($groupe as $element) {
                $texte = $textes[$element->adresse] ?? null;
                if ($texte === null) {
                    continue;
                }
                try {
                    $adresse = $moteur->chercher($texte, 'page');
                } catch (ErreurMoteur) {
                    continue;
                }

                if ($element instanceof MarquePage
                    && MarquePage::query()->where('user_id', $this->userId)->where('bibliotheque', $local)->where('adresse', $adresse)->where('id', '!=', $element->id)->exists()) {
                    $element->delete(); // le marque-page existe déjà ici : fusion (règle 20)

                    continue;
                }

                $element->forceFill(['bibliotheque' => $local, 'adresse' => $adresse, 'a_convertir' => false])->save();
            }
        }

        ImportEtat::query()->updateOrCreate(['user_id' => $this->userId], ['derniere_tentative_le' => now()]);
    }
}
