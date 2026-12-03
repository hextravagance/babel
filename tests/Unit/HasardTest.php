<?php

use App\Services\Babel\Hasard;
use Babel\Moteur\Moteur;
use Tests\TestCase;

/*
 * F7 : la page au hasard. Sur 10 000 tirages, murs, étagères, volumes et pages sortent à parts égales,
 * et le nom d'hexagone a 3 004 caractères environ 79 % du temps, 3 003 environ 20 %, moins de 1 % plus
 * court (cahier des charges). Les seuils correspondent à une fausse alerte sur un million : le test
 * ne doit jamais échouer par malchance, mais un tirage biaisé (modulo, mauvais alphabet) le fait échouer.
 */

uses(TestCase::class);

beforeEach(function () {
    config(['babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=']);
    app()->forgetInstance(Moteur::class);
});

it('calcule exactement la part des longueurs de nom d\'hexagone', function () {
    $theorie = Hasard::longueursTheoriques();

    expect(array_slice(array_keys($theorie), 0, 3))->toBe([3004, 3003, 3002])
        ->and(round($theorie[3004], 4))->toBe(0.7902)
        ->and(round($theorie[3003], 4))->toBe(0.2040)
        ->and(1 - $theorie[3004] - $theorie[3003])->toBeLessThan(0.01);
});

it('sépare un tirage uniforme d\'un tirage biaisé avec le khi-deux', function () {
    $uniforme = array_fill(1, 410, 25);
    $biaise = $uniforme;
    $biaise[1] += 200; // une page qui sort neuf fois plus souvent

    expect(Hasard::khiDeux($uniforme))->toBe(0.0)
        ->and(Hasard::khiDeux($biaise))->toBeGreaterThan(Hasard::seuilKhiDeux(409))
        // Wilson-Hilferty, contre la table : khi-deux à 30 ddl, p = 0,001 → 59,70
        ->and(Hasard::seuilKhiDeux(30, 3.090))->toEqualWithDelta(59.70, 0.2);
});

it('répartit 10 000 pages tirées au hasard comme le prévoit le cahier des charges', function () {
    $tirages = 10_000;
    $r = app(Hasard::class)->repartition($tirages);

    foreach (['murs' => 4, 'etageres' => 5, 'volumes' => 32, 'pages' => 410] as $cle => $valeurs) {
        expect($r[$cle])->toHaveCount($valeurs)
            ->and(array_sum($r[$cle]))->toBe($tirages)
            ->and(Hasard::khiDeux($r[$cle]))->toBeLessThan(Hasard::seuilKhiDeux($valeurs - 1), "$cle : répartition non uniforme");
    }

    $part = fn (int $longueur): float => ($r['longueurs'][$longueur] ?? 0) / $tirages;
    expect($part(3004))->toBeGreaterThan(0.77)->toBeLessThan(0.81)
        ->and($part(3003))->toBeGreaterThan(0.18)->toBeLessThan(0.23)
        ->and(1 - $part(3004) - $part(3003))->toBeLessThan(0.015)
        ->and(max(array_keys($r['longueurs'])))->toBeLessThanOrEqual(Moteur::LONGUEUR_MAX_HEXAGONE);
})->group('statistique');

it('montre la répartition avec php artisan babel:hasard', function () {
    $this->artisan('babel:hasard', ['--tirages' => 2000])
        ->expectsOutputToContain('Répartition conforme')
        ->assertSuccessful();
})->group('statistique');
