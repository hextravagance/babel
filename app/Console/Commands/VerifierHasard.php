<?php

namespace App\Console\Commands;

use App\Services\Babel\Hasard;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * F7 : tire des milliers de pages au hasard et montre leur répartition. Murs, étagères, volumes et
 * pages doivent sortir à parts égales (khi-deux sous le seuil) ; la longueur du nom d'hexagone doit
 * suivre le calcul exact (environ 79 % à 3 004 caractères, 20 % à 3 003, moins de 1 % plus court).
 */
#[Signature('babel:hasard {--tirages=10000 : nombre de pages à tirer}')]
#[Description('Vérifie la répartition des pages tirées au hasard (F7)')]
class VerifierHasard extends Command
{
    public function handle(Hasard $hasard): int
    {
        $tirages = max(100, (int) $this->option('tirages'));
        $this->info("Tirage de {$tirages} pages au hasard…");
        $debut = microtime(true);
        $r = $hasard->repartition($tirages);
        $this->line(sprintf('  %.1f s, soit %.2f ms par tirage', microtime(true) - $debut, (microtime(true) - $debut) / $tirages * 1000));

        $lignes = [];
        $uniforme = true;
        foreach (['murs' => 'Mur', 'etageres' => 'Étagère', 'volumes' => 'Volume', 'pages' => 'Page'] as $cle => $nom) {
            $khi = Hasard::khiDeux($r[$cle]);
            $seuil = Hasard::seuilKhiDeux(count($r[$cle]) - 1);
            $uniforme = $uniforme && $khi < $seuil;
            $lignes[] = [
                $nom, count($r[$cle]), number_format($tirages / count($r[$cle]), 1, ',', ' '),
                min($r[$cle]).' – '.max($r[$cle]), number_format($khi, 1, ',', ' '), number_format($seuil, 1, ',', ' '),
                $khi < $seuil ? 'uniforme' : 'NON UNIFORME',
            ];
        }
        $this->table(['Coordonnée', 'Valeurs', 'Attendu par valeur', 'Observé (min – max)', 'Khi-deux', 'Seuil', 'Verdict'], $lignes);

        $theorie = Hasard::longueursTheoriques();
        $lignes = [];
        $conforme = true;
        foreach ($theorie + $r['longueurs'] as $longueur => $_) {
            $observe = ($r['longueurs'][$longueur] ?? 0) / $tirages;
            $attendu = $theorie[$longueur] ?? 0.0;
            // 5 écarts-types : un écart plus grand n'arrive presque jamais par hasard
            $tolerance = 5 * sqrt(max($attendu * (1 - $attendu), 1 / $tirages) / $tirages);
            $ok = abs($observe - $attendu) <= $tolerance;
            $conforme = $conforme && $ok;
            $lignes[] = [number_format($longueur, 0, ',', ' '), self::pourcent($attendu), self::pourcent($observe), $ok ? 'conforme' : 'ÉCART'];
        }
        $this->table(['Longueur du nom d\'hexagone', 'Attendu', 'Observé', 'Verdict'], $lignes);

        if ($uniforme && $conforme) {
            $this->info('Répartition conforme : chaque page a la même chance.');

            return self::SUCCESS;
        }

        $this->error('Répartition suspecte : relancez avec plus de tirages, puis vérifiez le tirage.');

        return self::FAILURE;
    }

    private static function pourcent(float $part): string
    {
        return number_format($part * 100, 2, ',', ' ').' %';
    }
}
