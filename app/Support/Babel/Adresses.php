<?php

namespace App\Support\Babel;

use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;

/**
 * Contrôles d'adresse et de bibliothèque communs à la porte application (F5, `valider`).
 * Une adresse ne se corrige pas : elle est acceptée telle quelle ou refusée.
 */
final class Adresses
{
    public function __construct(private readonly Moteur $moteur) {}

    public function locale(): string
    {
        return (string) config('bibliotheque.identifiant');
    }

    /** F5 : lève l'erreur du contrat (422, ou 404 si seule la page n'existe pas) pour une adresse de page. */
    public function validerPage(string $adresse): void
    {
        try {
            $this->moteur->lire($adresse);
        } catch (ErreurMoteur $e) {
            throw ErreurApi::depuisMoteur($e);
        }
    }

    /** Une adresse de page ou de livre : retourne 'page' ou 'livre'. */
    public function validerCible(string $adresse): string
    {
        if (str_contains($adresse, ':')) {
            $this->validerPage($adresse);

            return 'page';
        }

        // Un livre : on contrôle les cinq champs avec la page 1, sans retenir l'erreur sur `page`.
        try {
            $this->moteur->lire($adresse.':1');
        } catch (ErreurMoteur $e) {
            $erreurs = array_values(array_filter($e->versTableau(), fn (array $x): bool => $x['champ'] !== 'page'));
            if ($erreurs !== []) {
                $horsLimites = array_filter($erreurs, fn (array $x): bool => $x['code'] !== 'ERR_OUT_OF_BOUNDS') === [];
                throw new ErreurApi($horsLimites ? 404 : 422, $erreurs);
            }
        }

        return 'livre';
    }

    public static function livreDe(string $adresse): string
    {
        $position = strrpos($adresse, ':');

        return $position === false ? $adresse : substr($adresse, 0, $position);
    }

    /**
     * La bibliothèque désignée : absente ou égale à la nôtre, c'est la locale ; sinon elle doit
     * figurer dans l'annuaire, sinon 404 ERR_UNKNOWN_LIBRARY.
     */
    public function bibliotheque(mixed $identifiant, string $champ = 'bibliotheque'): string
    {
        if ($identifiant === null || $identifiant === '' || $identifiant === $this->locale()) {
            return $this->locale();
        }

        if (is_string($identifiant) && preg_match('/^[a-z0-9][a-z0-9-]{1,31}$/', $identifiant) === 1
            && Bibliotheque::query()->where('identifiant', $identifiant)->exists()) {
            return $identifiant;
        }

        throw ErreurApi::une(404, 'ERR_UNKNOWN_LIBRARY', $champ, 'Cette bibliothèque ne fait pas partie du réseau.');
    }

    public function estLocale(string $bibliotheque): bool
    {
        return $bibliotheque === $this->locale();
    }
}