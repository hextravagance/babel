<?php

use App\Support\Babel\Valideur;
use Babel\Moteur\Erreur\ErreurMoteur;
use Babel\Moteur\Moteur;

/*
 * F5 `valider`, écrit à la main (App\Support\Babel\Valideur). On le confronte au moteur, qui sert de
 * référence : pour toute adresse, les deux doivent rendre les mêmes erreurs, dans le même ordre.
 */

function moteurDeTest(): Moteur
{
    static $moteur = null;

    return $moteur ??= Moteur::depuisConfiguration('base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=');
}

/** Les erreurs du moteur pour cette adresse, sous la forme [code, champ] (liste vide si elle se lit). */
function erreursDuMoteur(string $adresse): array
{
    try {
        moteurDeTest()->lire($adresse);

        return [];
    } catch (ErreurMoteur $e) {
        return array_map(fn (array $x) => [$x['code'], $x['champ']], $e->versTableau());
    }
}

function erreursDuValideur(array $erreurs): array
{
    return array_map(fn (array $x) => [$x['code'], $x['champ']], $erreurs);
}

function hexagoneVoisin(int $decalage): string
{
    return gmp_strval(gmp_add(gmp_init(Valideur::dernierHexagone(), 36), $decalage), 36);
}

it('donne le dernier hexagone du contrat', function () {
    expect(Valideur::dernierHexagone())->toStartWith('4rlo36cpsg3r9uo1m4u31xzyrdgxzzyetdjtaspa');
});

it('accepte les adresses bien écrites et refuse le reste, champ par champ', function () {
    $dernier = Valideur::dernierHexagone();

    expect(Valideur::page('0-w1-s1-v1:1'))->toBe([]);
    expect(Valideur::page('babel-w2-s3-v17:204'))->toBe([]);
    expect(Valideur::page("$dernier-w1-s1-v1:1"))->toBe([]);

    expect(erreursDuValideur(Valideur::page('ABC-w9-s1-v1:1')))->toBe([['ERR_INVALID_HEX_CHARS', 'hexagone'], ['ERR_OUT_OF_BOUNDS', 'mur']]);
    expect(erreursDuValideur(Valideur::page('0-w1-s1-v1')))->toBe([['ERR_INVALID_ADDRESS_SYNTAX', 'page']]);
    expect(erreursDuValideur(Valideur::page('0-w1-s1-v33:1')))->toBe([['ERR_OUT_OF_BOUNDS', 'volume']]);
    expect(erreursDuValideur(Valideur::page("$dernier-w1-s1-v1:2")))->toBe([['ERR_OUT_OF_BOUNDS', 'adresse']]);
    expect(erreursDuValideur(Valideur::page(hexagoneVoisin(1).'-w1-s1-v1:1')))->toBe([['ERR_OUT_OF_BOUNDS', 'hexagone']]);
    expect(Valideur::page('0-w1-s1-v33:1')[0]['message'])->toBe('Le volume doit être compris entre 1 et 32.');
});

it('repère les adresses bien écrites mais inexistantes (404) et les autres (422)', function () {
    expect(Valideur::seulementHorsLimites(Valideur::page('0-w1-s1-v33:1')))->toBeTrue();
    expect(Valideur::seulementHorsLimites(Valideur::page('ABC-w9-s1-v1:1')))->toBeFalse();
    expect(Valideur::seulementHorsLimites([]))->toBeFalse();
});

it('valide une adresse de livre, y compris dans le dernier hexagone', function () {
    $dernier = Valideur::dernierHexagone();

    expect(Valideur::livre('babel-w2-s3-v17'))->toBe([]);
    expect(Valideur::livre("$dernier-w1-s1-v1"))->toBe([]);
    expect(erreursDuValideur(Valideur::livre("$dernier-w1-s1-v2")))->toBe([['ERR_OUT_OF_BOUNDS', 'adresse']]);
    expect(erreursDuValideur(Valideur::livre('babel-w2-s3-v17:204')))->toBe([['ERR_INVALID_ADDRESS_SYNTAX', 'adresse']]);
});

it('rend les mêmes erreurs que le moteur sur les cas limites', function () {
    $dernier = Valideur::dernierHexagone();
    $cas = [
        '', 'x', '-', '0', '-w1-s1-v1:1', '00-w1-s1-v1:1', '0-w1-s1-v1:1:2', '0-w1-s1-v1:', '0-w1-s1-v1:0',
        '0-w1-s1-v1:410', '0-w1-s1-v1:411', '0-w1-s1-v1:0410', '0-w1-s1-v1:+1', '0-w1-s1-v1:-1', '0-w0-s1-v1:1',
        '0-w5-s6-v33:411', '0-W1-s1-v1:1', ' 0-w1-s1-v1:1', '0-w1-s1-v1:1 ', "0-w1-s1-v1:1\n", 'é-w1-s1-v1:1',
        '0-w99999999999999999999-s1-v1:1', '0-w1-s1-v1:1000', '0-ws1-v1:1', '0--w1-s1-v1:1',
        str_repeat('z', 3004).'-w1-s1-v1:1', str_repeat('z', 3005).'-w1-s1-v1:1', '1'.str_repeat('0', 3003).'-w1-s1-v1:1',
        "$dernier-w1-s1-v1:1", "$dernier-w1-s1-v1:2", "$dernier-w4-s5-v32:410", "$dernier-w2-s1-v1:1",
        hexagoneVoisin(1).'-w1-s1-v1:1', hexagoneVoisin(-1).'-w4-s5-v32:410', hexagoneVoisin(1).'-w9-s1-v1:1',
    ];

    foreach ($cas as $adresse) {
        expect(erreursDuValideur(Valideur::page($adresse)))->toBe(erreursDuMoteur($adresse), "adresse : « $adresse »");
    }
});

it('rend les mêmes erreurs que le moteur sur 3 000 adresses tirées au hasard', function () {
    mt_srand(506);
    $dernier = Valideur::dernierHexagone();
    $hexagones = ['', '0', '00', '01', 'a', 'Z', 'é', 'babel', '1x', $dernier, hexagoneVoisin(1), hexagoneVoisin(-1), hexagoneVoisin(36), substr($dernier, 0, -1)];
    $nombres = ['', '0', '1', '2', '4', '5', '9', '01', '17', '32', '33', '204', '410', '411', '999', '1000', '+1', '-1', 'a', ' 1', '1.0'];
    $choisir = fn (array $liste) => $liste[mt_rand(0, count($liste) - 1)];

    for ($i = 0; $i < 3000; $i++) {
        $hexagone = mt_rand(0, 3) === 0 ? base_convert((string) mt_rand(0, PHP_INT_MAX >> 8), 10, 36) : $choisir($hexagones);
        $adresse = sprintf('%s-w%s-s%s-v%s', $hexagone, $choisir($nombres), $choisir($nombres), $choisir($nombres));
        $adresse .= match (mt_rand(0, 5)) {
            0 => '',
            1 => ':'.$choisir($nombres).':'.$choisir($nombres),
            default => ':'.$choisir($nombres),
        };

        expect(erreursDuValideur(Valideur::page($adresse)))->toBe(erreursDuMoteur($adresse), "adresse : « $adresse »");

        if (! str_contains($adresse, ':')) {
            // Un livre se contrôle comme sa page 1 : mêmes erreurs que le moteur sur « livre:1 ».
            expect(erreursDuValideur(Valideur::livre($adresse)))->toBe(erreursDuMoteur($adresse.':1'), "livre : « $adresse »");
        }
    }
});
