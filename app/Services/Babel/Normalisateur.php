<?php

namespace App\Services\Babel;

/**
 * La normalisation commune (F3). Sans elle, la même phrase ne donnerait pas le même texte
 * cherché d'une bibliothèque à l'autre, et le moteur refuse un texte non normalisé.
 *
 * 1. minuscules ; 2. accents et cédille retirés, œ → oe, æ → ae ;
 * 3. tout caractère hors des 29 symboles devient une espace ;
 * 4. les espaces qui se suivent se réduisent à une ; 5. espaces de bord retirées.
 */
final class Normalisateur
{
    private const LIGATURES = ['œ' => 'oe', 'æ' => 'ae'];

    /** Étapes 1 à 5 : modes exact et bruit. */
    public static function normaliser(string $texte): string
    {
        $texte = self::jusquALetape3($texte);
        $texte = preg_replace('/ +/', ' ', $texte) ?? '';

        return trim($texte, ' ');
    }

    /** Étapes 1 à 3 seulement : mode page, où les espaces doubles et de bord font partie du texte. */
    public static function normaliserPourPage(string $texte): string
    {
        return self::jusquALetape3($texte);
    }

    private static function jusquALetape3(string $texte): string
    {
        // Un texte qui n'est pas de l'UTF-8 valide ne peut pas contenir de lettres : tout devient espace.
        if (! mb_check_encoding($texte, 'UTF-8')) {
            $texte = mb_convert_encoding($texte, 'UTF-8', 'UTF-8');
        }

        $texte = mb_strtolower($texte, 'UTF-8');
        $texte = strtr($texte, self::LIGATURES);

        // Décomposition (NFD) puis retrait des diacritiques : é → e, ç → c.
        if (class_exists(\Normalizer::class)) {
            $decompose = \Normalizer::normalize($texte, \Normalizer::FORM_D);
            if (is_string($decompose)) { // false si le texte ne peut pas être décomposé
                $texte = preg_replace('/\p{Mn}+/u', '', $decompose) ?? $texte;
            }
        }

        // Tout ce qui n'est pas dans les 29 symboles (a-z, espace, virgule, point) devient une espace.
        return preg_replace('/[^a-z ,.]/u', ' ', $texte) ?? '';
    }
}
