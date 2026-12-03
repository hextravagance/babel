<?php

use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Support\Facades\Http;

/*
 * Le modèle logique des données du cahier des charges (livrable 3) : la table ADRESSE (règles 1 à 4),
 * notre bibliothèque comme une ligne (règle 5), le marquage des textes bannis (règle 18) et les
 * compteurs du jour (règle 21).
 */

beforeEach(function () {
    config([
        'babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=',
        'bibliotheque.identifiant' => 'exemple',
    ]);
    app()->forgetInstance(Moteur::class);
});

/** Un passage de la page, déjà normalisé (le texte d'une page n'a que les 29 symboles). */
function passageDe(string $adresse, int $debut = 100): string
{
    return trim(substr(app(Moteur::class)->lire($adresse), $debut, 25));
}

it('enregistre une adresse une seule fois, coordonnées en colonnes et empreintes SHA-256', function () {
    $a = Adresse::enregistrer('exemple', 'z9-w4-s5-v32:410');
    $b = Adresse::enregistrer('exemple', 'z9-w4-s5-v32:410');

    expect($b->id)->toBe($a->id)->and(Adresse::count())->toBe(1);
    expect([$a->hexagone, $a->mur, $a->etagere, $a->volume, $a->page])->toBe(['z9', 4, 5, 32, 410]);
    expect($a->empreinte)->toBe(hash('sha256', 'z9-w4-s5-v32:410'))
        ->and($a->empreinte_livre)->toBe(hash('sha256', 'z9-w4-s5-v32'))
        ->and($a->ecriture())->toBe('z9-w4-s5-v32:410');

    // Un livre entier est une adresse sans page (règle 4)
    expect(Adresse::enregistrer('exemple', 'z9-w4-s5-v32')->page)->toBeNull();

    // La même adresse dans une autre bibliothèque est une autre ligne
    expect(Adresse::enregistrer('voisine', 'z9-w4-s5-v32:410')->id)->not->toBe($a->id);
});

it('tient notre bibliothèque pour une ligne comme les autres, la seule locale', function () {
    $ici = Adresse::enregistrer('exemple', '0-w1-s1-v1:1');
    $ailleurs = Adresse::enregistrer('inconnue', '0-w1-s1-v1:1');

    expect($ici->estLocale())->toBeTrue()->and($ailleurs->estLocale())->toBeFalse();
    expect(Bibliotheque::query()->where('est_locale', true)->count())->toBe(1);
    // Une bibliothèque que l'annuaire ne nous a pas donnée est retenue, sans URL
    expect(Bibliotheque::firstWhere('identifiant', 'inconnue')->url)->toBeNull();

    // Si l'identifiant change dans la configuration, notre ligne le suit
    config(['bibliotheque.identifiant' => 'renommee']);
    expect(Bibliotheque::locale()->id)->toBe($ici->bibliotheque_id)->and(Bibliotheque::locale()->identifiant)->toBe('renommee');
});

it('marque les adresses enregistrées quand un texte banni est appliqué, et retire la marque quand il est levé', function () {
    $visee = Adresse::enregistrer('exemple', '0-w1-s1-v1:2');
    $autre = Adresse::enregistrer('exemple', '0-w1-s1-v1:1');
    expect($visee->estMarquee())->toBeFalse();

    $texte = TexteBanni::bannir(passageDe('0-w1-s1-v1:2'));

    expect($visee->refresh()->texte_banni_id)->toBe($texte->id)->and($autre->refresh()->estMarquee())->toBeFalse();

    $texte->decider('rejete');
    expect($visee->refresh()->estMarquee())->toBeFalse();
});

it('vérifie une adresse dès qu\'on publie vers elle', function () {
    $texte = TexteBanni::bannir(passageDe('0-w1-s1-v1:3'));
    $auteur = User::factory()->create();

    $annotation = Annotation::create(['user_id' => $auteur->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:3')->id, 'contenu' => 'x', 'est_publique' => true]);

    expect($annotation->adresse->texte_banni_id)->toBe($texte->id);
});

it('marque l\'adresse d\'un livre dont une des 410 pages contient le texte banni', function () {
    TexteBanni::bannir(passageDe('0-w1-s1-v1:200'));
    $lien = LienCourt::create(['slug' => 'livre123', 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1')->id, 'expire_le' => now()->addDay()]);

    expect($lien->adresse->estMarquee())->toBeTrue()->and($lien->niveau())->toBe('livre');
    $this->getJson('/api/v1/app/liens-courts/livre123')->assertNotFound();
});

it('met en attente les adresses d\'un pair, puis la tâche de fond les relit chez lui', function () {
    $voisine = Bibliotheque::create(['identifiant' => 'voisine', 'nom' => 'Voisine', 'url' => 'http://voisine.test', 'etat' => 'en_ligne']);
    $chezElle = str_repeat('a', 1000).'propos interdit'.str_repeat('b', 3200 - 1015);
    $repond = false;
    Http::fake(function () use (&$repond, $chezElle) {
        return $repond
            ? Http::response(['bibliotheque' => 'voisine', 'elements' => [['adresse' => '0-w1-s1-v1:1', 'texte' => $chezElle, 'erreurs' => null]]])
            : Http::response('boum', 500);
    });

    $adresse = Adresse::enregistrer('voisine', '0-w1-s1-v1:1');
    TexteBanni::bannir('propos interdit');

    // La voisine ne répond pas : l'adresse reste à vérifier
    expect($adresse->refresh()->verifiee_le)->toBeNull()->and($adresse->estMarquee())->toBeFalse();
    $this->artisan('babel:marquer')->expectsOutputToContain('1 en attente')->assertSuccessful();

    $repond = true;
    $voisine->forceFill(['etat' => 'en_ligne', 'echecs' => 0])->save();
    $this->artisan('babel:marquer')->expectsOutputToContain('1 adresse(s) vérifiée(s)')->assertSuccessful();
    expect($adresse->refresh()->estMarquee())->toBeTrue()->and($adresse->verifiee_le)->not->toBeNull();
});

it('retrouve tous les marque-pages d\'un livre par l\'empreinte du livre', function () {
    $membre = User::factory()->create();
    $jeton = $membre->createToken('test')->plainTextToken;
    foreach (['0-w1-s1-v1:1', '0-w1-s1-v1:9', '0-w1-s1-v2:1'] as $adresse) {
        MarquePage::create(['user_id' => $membre->id, 'adresse_id' => Adresse::enregistrer('exemple', $adresse)->id]);
    }

    $r = $this->getJson('/api/v1/app/moi/marque-pages?livre=0-w1-s1-v1', ['Authorization' => "Bearer $jeton"])->assertOk();

    expect(array_column($r->json('elements'), 'adresse'))->toEqualCanonicalizing(['0-w1-s1-v1:1', '0-w1-s1-v1:9']);
});

it('compte les pages lues et les recherches du jour, sans rien garder de personnel', function () {
    $this->getJson('/api/v1/pages/0-w1-s1-v1:1')->assertOk();
    $this->postJson('/api/v1/lectures', ['adresses' => ['0-w1-s1-v1:1', 'MAL-ECRITE', '0-w1-s1-v1:2']])->assertOk();
    $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertOk();
    $this->postJson('/api/v1/recherches', ['texte' => 'bonjour', 'mode' => 'exact'])->assertOk();

    $jour = ActiviteJour::query()->sole();
    expect([$jour->pages_lues, $jour->recherches])->toBe([4, 1]);
    expect(array_keys($jour->getAttributes()))->toBe(['jour', 'pages_lues', 'recherches']);
});
