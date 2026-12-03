<?php

namespace App\Services\Babel;

use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use RuntimeException;

/**
 * A7 : relève chez chaque pair en ligne les textes qu'il a bannis (GET /textes-bannis, jeton réseau).
 * Ils arrivent « proposés » : l'administrateur décide ensuite de les appliquer chez nous ou non.
 * Un texte relevé chez un pair n'est jamais republié par notre propre GET /textes-bannis.
 */
final class ReleveTextesBannis
{
    public function __construct(private readonly PairClient $pairs) {}

    /**
     * @return array{pairs: int, nouveaux: int, injoignables: list<string>}
     *
     * @throws RuntimeException sans jeton réseau configuré
     */
    public function relever(): array
    {
        $jeton = config('bibliotheque.jeton_reseau');
        if (! is_string($jeton) || $jeton === '') {
            throw new RuntimeException('Aucun jeton réseau : renseignez BABEL_JETON_RESEAU dans .env.');
        }

        $bilan = ['pairs' => 0, 'nouveaux' => 0, 'injoignables' => []];

        $pairs = Bibliotheque::query()->pairs()->whereNotNull('url')->where('etat', '!=', 'hors_ligne')->orderBy('identifiant')->get();
        foreach ($pairs as $pair) {
            try {
                $reponse = $this->pairs->get($pair, '/textes-bannis', [], $jeton);
            } catch (ErreurApi) {
                $bilan['injoignables'][] = $pair->identifiant;

                continue;
            }

            $bilan['pairs']++;
            foreach (is_array($reponse['elements'] ?? null) ? $reponse['elements'] : [] as $element) {
                if (is_array($element) && $this->ajouter($element, $pair)) {
                    $bilan['nouveaux']++;
                }
            }
        }

        return $bilan;
    }

    /**
     * Ajoute un texte relevé s'il respecte le contrat (texte normalisé, empreinte SHA-256 exacte) et
     * qu'on ne le connaît pas déjà. Le pair chez qui on le relève est retenu comme son origine.
     *
     * @param  array<mixed>  $element
     */
    private function ajouter(array $element, Bibliotheque $pair): bool
    {
        $texte = $element['texte'] ?? null;
        $empreinte = $element['empreinte'] ?? null;
        if (! is_string($texte) || $texte === '' || Normalisateur::normaliser($texte) !== $texte
            || ! is_string($empreinte) || ! hash_equals(hash('sha256', $texte), $empreinte)) {
            return false;
        }
        if (TexteBanni::query()->where('empreinte', $empreinte)->exists()) {
            return false;
        }

        $motif = $element['motif'] ?? null;
        TexteBanni::bannir($texte, is_string($motif) ? mb_substr($motif, 0, 500) : null, origine: $pair);

        return true;
    }
}
