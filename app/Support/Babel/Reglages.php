<?php

namespace App\Support\Babel;

use App\Models\Reglage;

/**
 * Les réglages de la bibliothèque (A8). L'administrateur les change dans le back-office ; tant qu'il
 * ne l'a pas fait, la valeur vient de la configuration (config/bibliotheque.php, donc de .env).
 */
final class Reglages
{
    /** Les réglages modifiables, et leur clé dans config/bibliotheque.php. */
    public const CLES = ['nom', 'description', 'application_web', 'inscriptions_ouvertes', 'duree_lien_visiteur_jours'];

    public static function nom(): string
    {
        return (string) self::valeur('nom');
    }

    public static function description(): string
    {
        return (string) self::valeur('description');
    }

    public static function applicationWeb(): ?string
    {
        $url = self::valeur('application_web');

        return is_string($url) && $url !== '' ? $url : null;
    }

    public static function inscriptionsOuvertes(): bool
    {
        return (bool) self::valeur('inscriptions_ouvertes');
    }

    public static function dureeLienVisiteurJours(): int
    {
        return max(1, (int) self::valeur('duree_lien_visiteur_jours'));
    }

    /** @return array<string, mixed> tous les réglages, pour le formulaire du back-office */
    public static function tous(): array
    {
        return array_combine(self::CLES, array_map(fn (string $cle) => self::valeur($cle), self::CLES));
    }

    /** @param array<string, mixed> $valeurs */
    public static function enregistrer(array $valeurs): void
    {
        foreach (array_intersect_key($valeurs, array_flip(self::CLES)) as $cle => $valeur) {
            Reglage::query()->updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
        }
    }

    private static function valeur(string $cle): mixed
    {
        $reglage = Reglage::query()->where('cle', $cle)->first();

        return $reglage !== null ? $reglage->valeur : config('bibliotheque.'.$cle);
    }
}
