<?php

namespace App\Services\Babel;

use Babel\Moteur\Moteur;
use RuntimeException;

/**
 * F7 : une page au hasard, chaque page ayant la même chance. On tire 3 200 symboles au hasard
 * (random_int, sûr), puis le moteur range ce texte (chercher en mode page) : comme le rangement est
 * une bijection, un texte uniforme donne une adresse uniforme.
 *
 * La répartition se vérifie sur un grand nombre de tirages : murs, étagères, volumes et pages à parts
 * égales (test du khi-deux), et la longueur du nom d'hexagone conforme au calcul exact.
 */
final class Hasard
{
    /** Le z d'une probabilité d'erreur d'environ un sur un million (unilatéral). */
    public const Z_SEUIL = 4.753;

    public function __construct(private readonly Moteur $moteur) {}

    public function tirer(): string
    {
        $alphabet = Moteur::ALPHABET;
        $dernier = strlen($alphabet) - 1;
        $texte = '';
        for ($i = 0; $i < Moteur::LONGUEUR_PAGE; $i++) {
            $texte .= $alphabet[random_int(0, $dernier)];
        }

        return $this->moteur->chercher($texte, 'page');
    }

    /**
     * Les comptes de n tirages, coordonnée par coordonnée.
     *
     * @return array{tirages: int, murs: non-empty-array<int, int>, etageres: non-empty-array<int, int>, volumes: non-empty-array<int, int>, pages: non-empty-array<int, int>, longueurs: array<int, int>}
     */
    public function repartition(int $tirages): array
    {
        $comptes = [
            'murs' => array_fill(1, Moteur::MURS, 0),
            'etageres' => array_fill(1, Moteur::ETAGERES, 0),
            'volumes' => array_fill(1, Moteur::VOLUMES, 0),
            'pages' => array_fill(1, Moteur::PAGES, 0),
            'longueurs' => [],
        ];

        for ($n = 0; $n < $tirages; $n++) {
            $adresse = $this->tirer();
            if (preg_match('/^([0-9a-z]+)-w(\d+)-s(\d+)-v(\d+):(\d+)$/', $adresse, $m) !== 1) {
                throw new RuntimeException("Adresse tirée mal formée : {$adresse}");
            }
            $comptes['murs'][(int) $m[2]]++;
            $comptes['etageres'][(int) $m[3]]++;
            $comptes['volumes'][(int) $m[4]]++;
            $comptes['pages'][(int) $m[5]]++;
            $longueur = strlen($m[1]);
            $comptes['longueurs'][$longueur] = ($comptes['longueurs'][$longueur] ?? 0) + 1;
        }
        krsort($comptes['longueurs']);

        return ['tirages' => $tirages] + $comptes;
    }

    /**
     * Le khi-deux d'une répartition contre l'uniforme.
     *
     * @param  array<int, int>  $comptes  une case par valeur possible
     */
    public static function khiDeux(array $comptes): float
    {
        $attendu = array_sum($comptes) / count($comptes);

        return array_sum(array_map(fn (int $observe): float => ($observe - $attendu) ** 2 / $attendu, $comptes));
    }

    /**
     * Le seuil au-delà duquel un khi-deux à ddl degrés de liberté n'arrive presque jamais par hasard
     * (approximation de Wilson-Hilferty, assez précise dès quelques degrés de liberté).
     */
    public static function seuilKhiDeux(int $ddl, float $z = self::Z_SEUIL): float
    {
        $a = 2 / (9 * $ddl);

        return $ddl * (1 - $a + $z * sqrt($a)) ** 3;
    }

    /**
     * La part exacte des hexagones dont le nom a chaque longueur (en base 36), calculée sur le nombre
     * d'hexagones : 29^3200 pages, 4 × 5 × 32 × 410 pages par hexagone.
     *
     * @return array<int, float> longueur => proportion (de 0 à 1), de la plus longue à la plus courte, au-delà de 0,01 %
     */
    public static function longueursTheoriques(): array
    {
        $hexagones = gmp_div_q(gmp_pow(29, Moteur::LONGUEUR_PAGE), Moteur::MURS * Moteur::ETAGERES * Moteur::VOLUMES * Moteur::PAGES);
        $parts = [];
        for ($longueur = strlen(gmp_strval(gmp_sub($hexagones, 1), 36)); $longueur > 1; $longueur--) {
            $plancher = gmp_pow(36, $longueur - 1);
            $plafond = gmp_pow(36, $longueur);
            $nombre = gmp_sub(gmp_cmp($hexagones, $plafond) < 0 ? $hexagones : $plafond, $plancher);
            $part = (int) gmp_strval(gmp_div_q(gmp_mul($nombre, 100_000_000), $hexagones)) / 100_000_000;
            if ($part < 0.0001) {
                break;
            }
            $parts[$longueur] = $part;
        }

        return $parts;
    }
}
