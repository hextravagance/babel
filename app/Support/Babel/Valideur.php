<?php

namespace App\Support\Babel;

use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\Erreur;
use Babel\Moteur\Moteur;

/**
 * F5 `valider` : contrôle une adresse sans lire la page.
 *
 * Forme : <hexagone>-w<mur>-s<étagère>-v<volume>:<page>. Toutes les erreurs sont renvoyées d'un coup,
 * dans l'ordre hexagone, mur, etagere, volume, page ; au plus une par champ, la première qui s'applique.
 *
 * - hexagone : base 36 minuscule (0-9, a-z), sans zéro de tête, au plus 3 004 caractères, et pas au-delà
 *   du dernier hexagone ;
 * - mur 1 à 4, étagère 1 à 5, volume 1 à 32, page 1 à 410 : décimaux sans zéro de tête ni signe ;
 * - le dernier hexagone ne contient qu'une page, w1-s1-v1:1 : toute autre adresse y est hors limites.
 *
 * Les codes et les champs sont ceux du contrat. Les messages lisibles viennent du vocabulaire d'erreurs
 * partagé avec le moteur (CodeErreur), pour que l'application web affiche partout les mêmes phrases.
 */
final class Valideur
{
    /** Pages par hexagone : 4 murs × 5 étagères × 32 volumes × 410 pages. */
    private const PAGES_PAR_HEXAGONE = Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES;

    /**
     * Une adresse de page. Liste vide : l'adresse est valide.
     *
     * @return list<array{code: string, champ: string, message: string}>
     */
    public static function page(string $adresse): array
    {
        return self::analyser($adresse, avecPage: true);
    }

    /**
     * Une adresse de livre entier, sans `:<page>` (seul un lien court peut viser un livre).
     *
     * @return list<array{code: string, champ: string, message: string}>
     */
    public static function livre(string $adresse): array
    {
        return self::analyser($adresse, avecPage: false);
    }

    /**
     * Vrai si toutes les erreurs sont des ERR_OUT_OF_BOUNDS : l'adresse est bien écrite, la page n'existe pas (404).
     *
     * @param  list<array{code: string, champ: string|null, message: string}>  $erreurs
     */
    public static function seulementHorsLimites(array $erreurs): bool
    {
        foreach ($erreurs as $erreur) {
            if ($erreur['code'] !== CodeErreur::HorsLimites->value) {
                return false;
            }
        }

        return $erreurs !== [];
    }

    /**
     * Le nom du dernier hexagone, en base 36. Il y a 29^3200 pages : le dernier hexagone est le quotient
     * de ce nombre par le nombre de pages d'un hexagone, et il ne contient que sa toute première page.
     */
    public static function dernierHexagone(): string
    {
        static $valeur = null;

        return $valeur ??= gmp_strval(gmp_div_q(gmp_pow(strlen(Moteur::ALPHABET), Moteur::LONGUEUR_PAGE), self::PAGES_PAR_HEXAGONE), 36);
    }

    /** @return list<array{code: string, champ: string, message: string}> */
    private static function analyser(string $adresse, bool $avecPage): array
    {
        $motif = $avecPage
            ? '/\A([^-]*)-w([^-]*)-s([^-]*)-v([^:]*)(?::(.*))?\z/s'
            : '/\A([^-]*)-w([^-]*)-s([^-]*)-v([^:]*)\z/s';

        if (preg_match($motif, $adresse, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return [self::erreur(CodeErreur::AdresseMalEcrite, 'adresse')];
        }

        $erreurs = [];
        $hexagone = self::hexagone((string) $m[1], $erreurs);
        $mur = self::champ('mur', $m[2], Moteur::MURS, $erreurs);
        $etagere = self::champ('etagere', $m[3], Moteur::ETAGERES, $erreurs);
        $volume = self::champ('volume', $m[4], Moteur::VOLUMES, $erreurs);
        $page = $avecPage ? self::champ('page', $m[5] ?? null, Moteur::PAGES, $erreurs) : 1;

        if ($erreurs !== []) {
            return $erreurs;
        }

        // Le dernier hexagone ne contient que la page w1-s1-v1:1 (et donc que le livre w1-s1-v1).
        if ($hexagone === self::dernierHexagone() && [$mur, $etagere, $volume, $page] !== [1, 1, 1, 1]) {
            return [self::erreur(CodeErreur::HorsLimites, 'adresse')];
        }

        return [];
    }

    /** @param list<array{code: string, champ: string, message: string}> $erreurs */
    private static function hexagone(string $brut, array &$erreurs): ?string
    {
        $code = match (true) {
            $brut === '' => CodeErreur::AdresseMalEcrite,
            preg_match('/\A[0-9a-z]+\z/', $brut) !== 1 => CodeErreur::HexagoneInvalide,
            strlen($brut) > 1 && $brut[0] === '0' => CodeErreur::AdresseMalEcrite,
            strlen($brut) > Moteur::LONGUEUR_MAX_HEXAGONE => CodeErreur::HorsLimites,
            self::comparerBase36($brut, self::dernierHexagone()) > 0 => CodeErreur::HorsLimites,
            default => null,
        };

        if ($code !== null) {
            $erreurs[] = self::erreur($code, 'hexagone');

            return null;
        }

        return $brut;
    }

    /** @param list<array{code: string, champ: string, message: string}> $erreurs */
    private static function champ(string $nom, ?string $valeur, int $maximum, array &$erreurs): ?int
    {
        if ($valeur === null || preg_match('/\A(0|[1-9][0-9]*)\z/', $valeur) !== 1) {
            $erreurs[] = self::erreur(CodeErreur::AdresseMalEcrite, $nom);

            return null;
        }
        // La longueur avant la conversion : « 99999999999999999999 » ne déborde pas.
        if (strlen($valeur) > 3 || (int) $valeur < 1 || (int) $valeur > $maximum) {
            $erreurs[] = self::erreur(CodeErreur::HorsLimites, $nom);

            return null;
        }

        return (int) $valeur;
    }

    /**
     * Compare deux nombres en base 36 écrits sans zéro de tête : le plus long est le plus grand, et à
     * longueur égale l'ordre des caractères (0-9 puis a-z) est celui des chiffres. Pas besoin de GMP.
     */
    private static function comparerBase36(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b) <=> 0;
    }

    /** @return array{code: string, champ: string, message: string} */
    private static function erreur(CodeErreur $code, string $champ): array
    {
        return (new Erreur($code, $champ))->versTableau();
    }
}
