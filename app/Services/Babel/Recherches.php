<?php

namespace App\Services\Babel;

use App\Exceptions\ErreurApi;
use App\Models\ActiviteJour;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;

/**
 * F3 puis F2 : normalise le texte et appelle le moteur. Partagé par la porte réseau
 * (POST /recherches) et la porte application (POST /app/recherches).
 */
final class Recherches
{
    public function __construct(private readonly Moteur $moteur) {}

    /**
     * @param  mixed  $texte  le champ reçu tel quel (null, absent ou vide donnent ERR_EMPTY_QUERY)
     * @param  mixed  $mode  le champ reçu tel quel
     * @return array{texte_normalise: string, mode: string, adresse: string}
     */
    public function chercher(mixed $texte, mixed $mode): array
    {
        $mode = is_string($mode) ? $mode : '';

        if ($texte !== null && ! is_string($texte)) {
            throw ErreurApi::parametreInvalide('texte', 'Le texte doit être une chaîne de caractères.');
        }

        $normalise = $mode === 'page'
            ? Normalisateur::normaliserPourPage($texte ?? '')
            : Normalisateur::normaliser($texte ?? '');

        try {
            $adresse = $this->moteur->chercher($normalise, $mode);
        } catch (ErreurMoteur $e) {
            throw ErreurApi::depuisMoteur($e);
        }

        ActiviteJour::compter('recherches');

        return ['texte_normalise' => $normalise, 'mode' => $mode, 'adresse' => $adresse];
    }
}
