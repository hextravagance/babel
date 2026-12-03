<?php

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/*
 * Conformité à openapi.yaml (contrat 1.1.0), porte application /api/v1/app.
 */

const A_CLE = 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=';
const P1 = '0-w1-s1-v1:1';
const P2 = '0-w1-s1-v1:2';
const P3 = '0-w1-s1-v1:3';

beforeEach(function () {
    config([
        'babel.cle' => A_CLE,
        'bibliotheque.identifiant' => 'exemple',
        'bibliotheque.nom' => "La bibliothèque d'exemple",
        'bibliotheque.inscriptions_ouvertes' => true,
        'bibliotheque.duree_lien_visiteur_jours' => 30,
        'bibliotheque.temps_reel' => null,
    ]);
    app()->forgetInstance(Moteur::class);
});

/** @return array{0: User, 1: array<string,string>} un membre et son en-tête Authorization */
function membre(array $attrs = []): array
{
    $user = User::factory()->create($attrs + ['name' => 'borges']);

    return [$user, ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken]];
}

/** Un appel JSON qui ne garde pas l'identité de l'appel précédent (le garde Sanctum met l'utilisateur en cache). */
function appel(string $methode, string $url, array $donnees = [], array $entetes = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->json($methode, '/api/v1/app'.$url, $donnees, $entetes);
}

function pair(string $id = 'voisine'): Bibliotheque
{
    return Bibliotheque::create(['identifiant' => $id, 'nom' => ucfirst($id), 'url' => "http://$id.test", 'etat' => 'en_ligne', 'application_web' => null]);
}

function codes(TestResponse $r): array
{
    return array_map(fn ($e) => [$e['code'], $e['champ']], $r->json('erreurs'));
}

function textePage(string $adresse): string
{
    return app(Moteur::class)->lire($adresse);
}

// ---- Infos et bibliothèques ------------------------------------------------------------

it('donne la configuration de la bibliothèque', function () {
    $r = appel('GET', '/infos')->assertOk();

    expect(array_keys($r->json()))->toBe(['identifiant', 'nom', 'description', 'empreinte_cle', 'algorithme', 'contrat', 'application_web', 'inscriptions_ouvertes', 'constantes', 'limites', 'reseau', 'temps_reel']);
    expect($r->json('empreinte_cle'))->toBe('f85a8e8ae6a8a1ceb96d8884d2d45c00c3cc73c95e1bdf4e5cba35664bb0c637');
    expect($r->json('constantes'))->toMatchArray(['alphabet' => 'abcdefghijklmnopqrstuvwxyz ,.', 'longueur_page' => 3200, 'murs' => 4, 'etageres' => 5, 'volumes' => 32, 'pages' => 410, 'longueur_max_hexagone' => 3004]);
    expect($r->json('constantes.dernier_hexagone'))->toStartWith('4rlo36cpsg3r9uo1m4u31xzyrdgxzzyetdjtaspa');
    expect($r->json('limites'))->toBe(['taille_lot_max' => 50, 'annotation_max' => 2000, 'motif_signalement_max' => 500, 'nom_collection_max' => 100, 'description_collection_max' => 1000, 'pseudo_max' => 30, 'mot_de_passe_min' => 8, 'duree_lien_visiteur_jours' => 30, 'import_max_octets' => 10485760]);
    expect($r->json('reseau'))->toBe(['delai_pair_ms' => 2000]);
    expect($r->json('temps_reel'))->toBeNull();
});

it('liste les bibliothèques, la locale en premier', function () {
    pair('voisine');
    $e = appel('GET', '/bibliotheques')->assertOk()->json('elements');

    expect(array_column($e, 'identifiant'))->toBe(['exemple', 'voisine']);
    expect($e[0])->toMatchArray(['est_locale' => true, 'etat' => 'en_ligne', 'dernier_contact_le' => null, 'cle_changee_le' => null]);
    expect($e[1])->toMatchArray(['est_locale' => false, 'etat' => 'en_ligne']);
    expect(array_keys($e[1]))->toBe(['identifiant', 'nom', 'description', 'est_locale', 'etat', 'dernier_contact_le', 'cle_changee_le', 'application_web']);
});

// ---- Comptes ---------------------------------------------------------------------------

it('inscrit un membre, ouvre une session, refuse un doublon', function () {
    $r = appel('POST', '/auth/inscription', ['pseudo' => 'borges', 'email' => 'b@example.test', 'mot_de_passe' => 'motdepasse'])->assertCreated();

    expect(array_keys($r->json()))->toBe(['jeton', 'type', 'utilisateur']);
    expect($r->json('type'))->toBe('Bearer')->and($r->json('jeton'))->not->toBeEmpty();
    expect(array_keys($r->json('utilisateur')))->toBe(['id', 'pseudo', 'email', 'role', 'cree_le']);
    expect($r->json('utilisateur'))->toMatchArray(['pseudo' => 'borges', 'email' => 'b@example.test', 'role' => 'membre']);
    expect($r->json('utilisateur.id'))->toBeString();

    // le jeton ouvre bien la session
    appel('GET', '/moi', [], ['Authorization' => 'Bearer '.$r->json('jeton')])->assertOk()->assertJsonPath('email', 'b@example.test');

    $d = appel('POST', '/auth/inscription', ['pseudo' => 'autre', 'email' => 'b@example.test', 'mot_de_passe' => 'motdepasse'])->assertStatus(409);
    expect(codes($d))->toBe([['ERR_ALREADY_EXISTS', 'email']]);
});

it('refuse une inscription invalide avec une erreur par champ, et inscriptions fermées', function () {
    $r = appel('POST', '/auth/inscription', ['pseudo' => str_repeat('x', 31), 'email' => 'pas-un-email', 'mot_de_passe' => 'court'])->assertStatus(422);
    expect(codes($r))->toBe([['ERR_INVALID_PARAMETER', 'pseudo'], ['ERR_INVALID_PARAMETER', 'email'], ['ERR_INVALID_PARAMETER', 'mot_de_passe']]);

    config(['bibliotheque.inscriptions_ouvertes' => false]);
    $f = appel('POST', '/auth/inscription', ['pseudo' => 'a', 'email' => 'a@example.test', 'mot_de_passe' => 'motdepasse'])->assertForbidden();
    expect(codes($f))->toBe([['ERR_REGISTRATION_CLOSED', null]]);
});

it('connecte un membre, refuse de la même façon un email inconnu et un mauvais mot de passe, et un compte suspendu', function () {
    User::factory()->create(['email' => 'm@example.test', 'password' => 'motdepasse']);

    appel('POST', '/auth/connexion', ['email' => 'm@example.test', 'mot_de_passe' => 'motdepasse'])->assertOk()->assertJsonStructure(['jeton', 'type', 'utilisateur' => ['id', 'pseudo', 'email', 'role', 'cree_le']]);

    $a = appel('POST', '/auth/connexion', ['email' => 'm@example.test', 'mot_de_passe' => 'faux'])->assertUnauthorized();
    $b = appel('POST', '/auth/connexion', ['email' => 'inconnu@example.test', 'mot_de_passe' => 'faux'])->assertUnauthorized();
    expect($a->json())->toBe($b->json());
    expect(codes($a))->toBe([['ERR_INVALID_CREDENTIALS', null]]);

    User::factory()->create(['email' => 's@example.test', 'password' => 'motdepasse', 'suspendu_le' => now()]);
    $s = appel('POST', '/auth/connexion', ['email' => 's@example.test', 'mot_de_passe' => 'motdepasse'])->assertForbidden();
    expect(codes($s))->toBe([['ERR_ACCOUNT_SUSPENDED', null]]);
});

it('répond 401 ERR_UNAUTHENTICATED sans jeton valide sur une route membre', function () {
    foreach ([['GET', '/moi'], ['GET', '/moi/marque-pages'], ['PUT', '/pages/'.P1.'/vote'], ['GET', '/moi/export'], ['POST', '/auth/deconnexion']] as [$m, $u]) {
        $r = appel($m, $u)->assertUnauthorized();
        expect(codes($r))->toBe([['ERR_UNAUTHENTICATED', null]]);
    }
    appel('GET', '/moi', [], ['Authorization' => 'Bearer faux'])->assertUnauthorized();
});

it('se déconnecte : le jeton est révoqué', function () {
    [, $h] = membre();
    appel('POST', '/auth/deconnexion', [], $h)->assertNoContent();
    appel('GET', '/moi', [], $h)->assertUnauthorized();
});

it('modifie le profil : pseudo libre, email et mot de passe demandent le mot de passe actuel', function () {
    [$u, $h] = membre(['password' => 'motdepasse']);

    appel('PATCH', '/moi', ['pseudo' => 'jorge'], $h)->assertOk()->assertJsonPath('pseudo', 'jorge');
    appel('PATCH', '/moi', [], $h)->assertStatus(422);

    $manque = appel('PATCH', '/moi', ['email' => 'nouveau@example.test'], $h)->assertStatus(422);
    expect(codes($manque))->toBe([['ERR_INVALID_PARAMETER', 'mot_de_passe_actuel']]);
    $faux = appel('PATCH', '/moi', ['email' => 'nouveau@example.test', 'mot_de_passe_actuel' => 'faux'], $h)->assertUnauthorized();
    expect(codes($faux))->toBe([['ERR_INVALID_CREDENTIALS', null]]);

    appel('PATCH', '/moi', ['email' => 'nouveau@example.test', 'mot_de_passe_actuel' => 'motdepasse'], $h)->assertOk()->assertJsonPath('email', 'nouveau@example.test');

    User::factory()->create(['email' => 'pris@example.test']);
    $d = appel('PATCH', '/moi', ['email' => 'pris@example.test', 'mot_de_passe_actuel' => 'motdepasse'], $h)->assertStatus(409);
    expect(codes($d))->toBe([['ERR_ALREADY_EXISTS', 'email']]);

    appel('PATCH', '/moi', ['mot_de_passe' => 'nouveaumdp1', 'mot_de_passe_actuel' => 'motdepasse'], $h)->assertOk();
    appel('POST', '/auth/connexion', ['email' => 'nouveau@example.test', 'mot_de_passe' => 'nouveaumdp1'])->assertOk();
});

it('supprime le compte avec ses données, ses signalements restent sans auteur', function () {
    [$u, $h] = membre(['password' => 'motdepasse']);
    [$autre, $hAutre] = membre();
    appel('POST', '/moi/marque-pages', ['adresse' => P1], $h)->assertCreated();
    appel('POST', '/moi/collections', ['nom' => 'C'], $h)->assertCreated();
    $annotation = appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'x', 'est_publique' => true], $h)->json('id');
    appel('POST', '/signalements', ['cible' => ['type' => 'annotation', 'id' => $annotation], 'motif' => 'bof'], $hAutre)->assertCreated();
    appel('POST', '/signalements', ['cible' => ['type' => 'collection', 'id' => '99'], 'motif' => 'inconnue'], $h)->assertNotFound();
    $sig = appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P1]], $h)->json('slug');
    appel('POST', '/signalements', ['cible' => ['type' => 'lien_court', 'id' => $sig], 'motif' => 'lien'], $hAutre)->assertCreated();

    appel('DELETE', '/moi', [], $h)->assertStatus(422);
    appel('DELETE', '/moi', ['mot_de_passe' => 'faux'], $h)->assertUnauthorized();
    appel('DELETE', '/moi', ['mot_de_passe' => 'motdepasse'], $h)->assertNoContent();

    expect(User::find($u->id))->toBeNull();
    expect(MarquePage::count())->toBe(0)->and(Collection::count())->toBe(0)->and(Annotation::count())->toBe(0)->and(LienCourt::count())->toBe(0);
    expect(Signalement::count())->toBe(0); // ceux qui visaient ses contenus partent avec
    appel('GET', '/moi', [], $h)->assertUnauthorized();
});

// ---- Lecture, hasard, votes ------------------------------------------------------------

it('tire une page au hasard, toujours lisible', function () {
    $a = appel('GET', '/hasard')->assertOk();
    expect(array_keys($a->json()))->toBe(['bibliotheque', 'adresse'])->and($a->json('bibliotheque'))->toBe('exemple');
    appel('GET', '/pages/'.$a->json('adresse'))->assertOk()->assertJsonPath('texte', textePage($a->json('adresse')));
    expect($a->json('adresse'))->not->toBe(appel('GET', '/hasard')->json('adresse'));
});

it('lit une page avec son contexte (score, vote, marque-page, annotations)', function () {
    [$moi, $h] = membre();
    [$autre, $hAutre] = membre(['name' => 'autre']);

    appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'publique de moi', 'est_publique' => true], $h)->assertCreated();
    appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'privée de moi', 'est_publique' => false], $h)->assertCreated();
    appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'privée autre', 'est_publique' => false], $hAutre)->assertCreated();
    Annotation::create(['user_id' => $autre->id, 'adresse_id' => Adresse::enregistrer('exemple', P1)->id, 'contenu' => 'masquée', 'est_publique' => true])
        ->forceFill(['masque_le' => now()])->save();
    appel('PUT', '/pages/'.P1.'/vote', ['valeur' => 1], $h)->assertOk();
    $marque = appel('POST', '/moi/marque-pages', ['adresse' => P1, 'titre' => 'Le tout début'], $h)->json('id');

    $r = appel('GET', '/pages/'.P1, [], $h)->assertOk();
    expect(array_keys($r->json()))->toBe(['bibliotheque', 'adresse', 'adresse_livre', 'texte', 'score', 'mon_vote', 'marque_page', 'annotations']);
    expect($r->json('adresse_livre'))->toBe('0-w1-s1-v1')->and($r->json('texte'))->toBe(textePage(P1));
    expect($r->json('score'))->toBe(2)->and($r->json('mon_vote'))->toBe(1);
    expect($r->json('marque_page'))->toBe(['id' => $marque, 'titre' => 'Le tout début']);
    expect(array_column($r->json('annotations'), 'contenu'))->toBe(['privée de moi', 'publique de moi']);
    expect(array_keys($r->json('annotations.0')))->toBe(['id', 'bibliotheque', 'adresse', 'contenu', 'est_publique', 'masquee', 'a_convertir', 'auteur', 'est_a_moi', 'cree_le', 'maj_le']);
    expect($r->json('annotations.0.auteur'))->toBe(['pseudo' => 'borges'])->and($r->json('annotations.0.est_a_moi'))->toBeTrue();

    // un visiteur ne voit que le public non masqué, sans vote ni marque-page
    $v = appel('GET', '/pages/'.P1)->assertOk();
    expect(array_column($v->json('annotations'), 'contenu'))->toBe(['publique de moi']);
    expect($v->json('mon_vote'))->toBeNull()->and($v->json('marque_page'))->toBeNull()->and($v->json('annotations.0.est_a_moi'))->toBeFalse();
});

it('cache aux autres les annotations publiques d\'une page qui contient un texte banni', function () {
    [, $h] = membre();
    appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'publique', 'est_publique' => true], $h)->assertCreated();
    TexteBanni::bannir(trim(substr(textePage(P1), 200, 20)));

    expect(appel('GET', '/pages/'.P1)->json('annotations'))->toBe([]);
    $moi = appel('GET', '/pages/'.P1, [], $h)->json('annotations.0');
    expect($moi['contenu'])->toBe('publique')->and($moi['masquee'])->toBeTrue(); // l'auteur la voit, masquée
});

it('contrôle l\'adresse et la bibliothèque de la page', function () {
    expect(codes(appel('GET', '/pages/ABC-w9-s1-v1:1')->assertStatus(422)))->toBe([['ERR_INVALID_HEX_CHARS', 'hexagone'], ['ERR_OUT_OF_BOUNDS', 'mur']]);
    expect(codes(appel('GET', '/pages/0-w1-s1-v33:1')->assertNotFound()))->toBe([['ERR_OUT_OF_BOUNDS', 'volume']]);
    expect(codes(appel('GET', '/pages/'.P1.'?bibliotheque=inconnue')->assertNotFound()))->toBe([['ERR_UNKNOWN_LIBRARY', 'bibliotheque']]);
    appel('GET', '/pages/'.P1.'?bibliotheque=exemple')->assertOk();
});

it('lit une page chez un pair, avec nos annotations dessus', function () {
    $pair = pair('voisine');
    $texte = textePage(P2);
    Http::fake(['voisine.test/*' => Http::response(['bibliotheque' => 'voisine', 'adresse' => P1, 'texte' => $texte])]);
    [$moi, $h] = membre();
    Annotation::create(['user_id' => $moi->id, 'adresse_id' => Adresse::enregistrer('voisine', P1)->id, 'contenu' => 'chez la voisine', 'est_publique' => true]);

    $r = appel('GET', '/pages/'.P1.'?bibliotheque=voisine', [], $h)->assertOk();
    expect($r->json('bibliotheque'))->toBe('voisine')->and($r->json('texte'))->toBe($texte)->and($r->json('annotations.0.contenu'))->toBe('chez la voisine');
    Http::assertSent(fn ($req) => str_ends_with(rawurldecode($req->url()), '/api/v1/pages/'.P1));
});

it('répond 502 quand le pair est éteint ou hors contrat, 503 quand il est occupé', function () {
    pair('voisine');
    $reponse = null;
    Http::fake(function () use (&$reponse) {
        return $reponse;
    });

    $reponse = Http::response('boum', 500);
    expect(codes(appel('GET', '/pages/'.P1.'?bibliotheque=voisine')->assertStatus(502)))->toBe([['ERR_PEER_UNREACHABLE', 'bibliotheque']]);

    $reponse = Http::response(['texte' => 'trop court']);
    appel('GET', '/pages/'.P1.'?bibliotheque=voisine')->assertStatus(502);

    // un 429 n'est pas un échec : 503 avec le Retry-After du pair, le compteur ne bouge pas
    $echecs = Bibliotheque::pairs()->first()->echecs;
    $reponse = Http::response(['erreurs' => []], 429, ['Retry-After' => '12']);
    $occupe = appel('GET', '/pages/'.P1.'?bibliotheque=voisine')->assertStatus(503)->assertHeader('Retry-After', '12');
    expect(codes($occupe))->toBe([['ERR_PEER_BUSY', 'bibliotheque']]);
    expect(Bibliotheque::pairs()->first()->echecs)->toBe($echecs);

    // trois échecs de suite : hors ligne
    expect(Bibliotheque::pairs()->first()->etat)->toBe('en_ligne');
    $reponse = Http::response('boum', 500);
    appel('GET', '/pages/'.P1.'?bibliotheque=voisine')->assertStatus(502);
    expect(Bibliotheque::pairs()->first()->etat)->toBe('en_ligne');
    appel('GET', '/pages/'.P1.'?bibliotheque=voisine')->assertStatus(502);
    expect(Bibliotheque::pairs()->first()->etat)->toBe('hors_ligne');
});

it('vote, remplace et retire son vote', function () {
    [, $h] = membre();
    [, $hAutre] = membre();

    $r = appel('PUT', '/pages/'.P1.'/vote', ['valeur' => 1], $h)->assertOk();
    expect($r->json())->toBe(['bibliotheque' => 'exemple', 'adresse' => P1, 'mon_vote' => 1, 'score' => 1]);
    appel('PUT', '/pages/'.P1.'/vote', ['valeur' => -1], $h)->assertOk()->assertJsonPath('mon_vote', -1)->assertJsonPath('score', -1);
    appel('PUT', '/pages/'.P1.'/vote', ['valeur' => 1], $hAutre)->assertOk()->assertJsonPath('score', 0);
    appel('DELETE', '/pages/'.P1.'/vote', [], $h)->assertOk()->assertJsonPath('mon_vote', null)->assertJsonPath('score', 1);
    appel('DELETE', '/pages/'.P1.'/vote', [], $h)->assertOk()->assertJsonPath('mon_vote', null); // sans vote, même réponse

    expect(codes(appel('PUT', '/pages/'.P1.'/vote', ['valeur' => 2], $h)->assertStatus(422)))->toBe([['ERR_INVALID_PARAMETER', 'valeur']]);
    appel('PUT', '/pages/0-w1-s1-v33:1/vote', ['valeur' => 1], $h)->assertNotFound();
    appel('PUT', '/pages/ABC-w9-s1-v1:1/vote', ['valeur' => 1], $h)->assertStatus(422);
});

// ---- Recherche -------------------------------------------------------------------------

it('cherche comme la porte réseau, et un membre garde la recherche dans son historique', function () {
    [, $h] = membre();

    $r = appel('POST', '/recherches', ['texte' => "Où est passé l'été ?", 'mode' => 'exact'], $h)->assertOk();
    expect(array_keys($r->json()))->toBe(['bibliotheque', 'texte_normalise', 'mode', 'adresse']);
    expect($r->json('texte_normalise'))->toBe('ou est passe l ete')->and($r->json('adresse'))->toEndWith('-w2-s1-v16:352');

    appel('POST', '/recherches', ['texte' => 'visiteur', 'mode' => 'exact'])->assertOk(); // pas d'historique
    expect(codes(appel('POST', '/recherches', ['texte' => '?!', 'mode' => 'exact'])->assertStatus(422)))->toBe([['ERR_EMPTY_QUERY', 'texte']]);

    $h1 = appel('GET', '/moi/recherches', [], $h)->assertOk();
    expect($h1->json('total'))->toBe(1);
    expect($h1->json('elements.0'))->toMatchArray(['texte' => 'ou est passe l ete', 'mode' => 'exact', 'portee' => 'locale']);
    expect(array_keys($h1->json('elements.0')))->toBe(['id', 'texte', 'mode', 'portee', 'cree_le']);
});

it('lance une recherche sur tout le réseau et en lit l\'état', function () {
    pair('voisine');
    pair('lointaine');
    Bibliotheque::create(['identifiant' => 'eteinte', 'nom' => 'Éteinte', 'url' => 'http://eteinte.test', 'etat' => 'hors_ligne']);
    Http::fake([
        'voisine.test/*' => Http::response(['bibliotheque' => 'voisine', 'texte_normalise' => 'ou est passe l ete', 'mode' => 'exact', 'adresse' => 'babel-w2-s3-v17:204']),
        'lointaine.test/*' => Http::response('trop lent', 500),
    ]);
    [, $h] = membre();
    $id = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';

    $r = appel('POST', '/recherches-reseau', ['identifiant' => $id, 'texte' => "Où est passé l'été ?", 'mode' => 'exact'], $h)->assertStatus(202);
    expect(array_keys($r->json()))->toBe(['identifiant', 'texte_normalise', 'mode', 'locale', 'interroges', 'absents', 'delai_pair_ms', 'canal']);
    expect($r->json('interroges'))->toBe(['lointaine', 'voisine'])->and($r->json('absents'))->toBe(['eteinte']);
    expect($r->json('locale.bibliotheque'))->toBe('exemple')->and($r->json('delai_pair_ms'))->toBe(2000)->and($r->json('canal'))->toBe("recherche-reseau.$id");

    // les tâches ont tourné après la réponse
    $e = appel('GET', "/recherches-reseau/$id")->assertOk();
    expect(array_keys($e->json()))->toBe(['identifiant', 'texte_normalise', 'mode', 'etat', 'locale', 'interroges', 'absents', 'resultats', 'lancee_le']);
    expect($e->json('etat'))->toBe('terminee')->and($e->json('resultats'))->toHaveCount(2);
    $parPair = collect($e->json('resultats'))->keyBy('bibliotheque');
    expect($parPair['voisine'])->toMatchArray(['statut' => 'trouve', 'adresse' => 'babel-w2-s3-v17:204', 'texte_normalise' => 'ou est passe l ete']);
    expect($parPair['lointaine'])->toMatchArray(['statut' => 'sans_reponse', 'adresse' => null, 'texte_normalise' => null]);
    expect(array_keys($parPair['voisine']))->toBe(['bibliotheque', 'statut', 'adresse', 'texte_normalise', 'recu_le']);

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/api/v1/recherches') && $req['texte'] === 'ou est passe l ete' && $req['mode'] === 'exact');
    expect(appel('GET', '/moi/recherches', [], $h)->json('elements.0.portee'))->toBe('reseau');

    expect(codes(appel('POST', '/recherches-reseau', ['identifiant' => $id, 'texte' => 'x', 'mode' => 'exact'])->assertStatus(409)))->toBe([['ERR_ALREADY_EXISTS', 'identifiant']]);
    appel('GET', '/recherches-reseau/'.'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')->assertNotFound();
    appel('POST', '/recherches-reseau', ['identifiant' => 'pas-un-uuid', 'texte' => 'x', 'mode' => 'exact'])->assertStatus(422);
});

it('classe un pair occupé dans la recherche réseau', function () {
    pair('voisine');
    Http::fake(['voisine.test/*' => Http::response([], 429)]);
    $id = '4f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';

    appel('POST', '/recherches-reseau', ['identifiant' => $id, 'texte' => 'bonjour', 'mode' => 'bruit'])->assertStatus(202);
    expect(appel('GET', "/recherches-reseau/$id")->json('resultats.0.statut'))->toBe('occupe');
    expect(Bibliotheque::pairs()->first()->echecs)->toBe(0); // un 429 n'est pas un échec
});

// ---- Liens courts ----------------------------------------------------------------------

it('crée et ouvre un lien court vers une page avec passage', function () {
    $passage = substr(textePage(P1), 5, 5);

    $r = appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'bibliotheque' => 'exemple', 'adresse' => P1], 'passage' => $passage, 'expire_le' => null])->assertCreated();
    expect(array_keys($r->json()))->toBe(['slug', 'cible', 'passage', 'visites', 'expire_le', 'cree_le']);
    expect($r->json('cible'))->toBe(['type' => 'adresse', 'bibliotheque' => 'exemple', 'adresse' => P1, 'niveau' => 'page']);
    expect($r->json('slug'))->toMatch('/^[A-Za-z0-9_-]{4,32}$/')->and($r->json('visites'))->toBe(0);
    // un visiteur : expiration obligatoire (durée maximale par défaut)
    expect(CarbonImmutable::parse($r->json('expire_le'))->diffInDays(now(), true))->toBeGreaterThan(29)->toBeLessThanOrEqual(30);

    $o = appel('GET', '/liens-courts/'.$r->json('slug'))->assertOk();
    expect(array_keys($o->json()))->toBe(['slug', 'cible', 'passage', 'expire_le']);
    expect($o->json('cible'))->toBe(['type' => 'adresse', 'bibliotheque' => 'exemple', 'adresse' => P1, 'niveau' => 'page', 'adresse_a_ouvrir' => P1]);
    expect($o->json('passage'))->toBe($passage);
    appel('GET', '/liens-courts/'.$r->json('slug'));
    expect(LienCourt::first()->visites)->toBe(2);
});

it('refuse un passage absent de la page ou posé sur un livre, et une expiration trop longue pour un visiteur', function () {
    $adr = ['type' => 'adresse', 'adresse' => P1];
    expect(codes(appel('POST', '/liens-courts', ['cible' => $adr, 'passage' => 'zzzzzzzzzzzzzzzzzzzzzzzzzzzz'])->assertStatus(422)))->toBe([['ERR_INVALID_PARAMETER', 'passage']]);
    appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1'], 'passage' => 'a'])->assertStatus(422);
    expect(codes(appel('POST', '/liens-courts', ['cible' => $adr, 'expire_le' => now()->addDays(90)->toIso8601String()])->assertStatus(422)))->toBe([['ERR_INVALID_PARAMETER', 'expire_le']]);
    appel('POST', '/liens-courts', ['cible' => $adr, 'expire_le' => now()->subDay()->toIso8601String()])->assertStatus(422);
    appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => 'ABC-w9-s1-v1:1']])->assertStatus(422);
    appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v33:1']])->assertNotFound();
    appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P1, 'bibliotheque' => 'inconnue']])->assertNotFound();
    appel('POST', '/liens-courts', ['cible' => ['type' => 'bidon']])->assertStatus(422);
});

it('permet à un membre un lien sans expiration, vers un livre, et ouvre la page 1', function () {
    [, $h] = membre();
    $r = appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1']], $h)->assertCreated();
    expect($r->json('expire_le'))->toBeNull()->and($r->json('cible.niveau'))->toBe('livre');

    $o = appel('GET', '/liens-courts/'.$r->json('slug'))->assertOk();
    expect($o->json('cible.adresse_a_ouvrir'))->toBe('0-w1-s1-v1:1')->and($o->json('cible.adresse'))->toBe('0-w1-s1-v1');
});

it('ouvre un lien vers une collection publique, répond 404 si elle devient privée, 410 si expiré', function () {
    [$moi, $h] = membre();
    $c = appel('POST', '/moi/collections', ['nom' => 'Pub', 'est_publique' => true], $h)->json('id');
    appel('POST', "/moi/collections/$c/pages", ['adresse' => P1], $h)->assertOk();
    $slug = appel('POST', '/liens-courts', ['cible' => ['type' => 'collection', 'id' => $c]], $h)->assertCreated()->json('slug');

    $o = appel('GET', "/liens-courts/$slug")->assertOk();
    expect($o->json('cible.type'))->toBe('collection')->and($o->json('cible.collection.nom'))->toBe('Pub')->and($o->json('cible.collection.pages.0.adresse'))->toBe(P1);

    appel('PATCH', "/moi/collections/$c", ['est_publique' => false], $h)->assertOk();
    expect(codes(appel('GET', "/liens-courts/$slug")->assertNotFound()))->toBe([['ERR_NOT_FOUND', 'slug']]);

    // un visiteur ne crée pas de lien vers une collection privée
    appel('POST', '/liens-courts', ['cible' => ['type' => 'collection', 'id' => $c]])->assertNotFound();

    LienCourt::query()->update(['expire_le' => now()->subMinute()]);
    expect(codes(appel('GET', "/liens-courts/$slug")->assertStatus(410)))->toBe([['ERR_SHORT_LINK_EXPIRED', 'slug']]);
    appel('GET', '/liens-courts/inconnu1')->assertNotFound();
});

it('ne s\'ouvre pas quand la page contient un texte banni appliqué', function () {
    $slug = appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P1]])->json('slug');
    appel('GET', "/liens-courts/$slug")->assertOk();

    TexteBanni::bannir(trim(substr(textePage(P1), 300, 20)));
    appel('GET', "/liens-courts/$slug")->assertNotFound();
});

it('liste et supprime ses liens courts', function () {
    [, $h] = membre();
    [, $hAutre] = membre();
    $a = appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P1]], $h)->json('slug');
    appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P2]], $h)->assertCreated();
    appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P3]], $hAutre)->assertCreated();

    $l = appel('GET', '/moi/liens-courts', [], $h)->assertOk();
    expect($l->json('total'))->toBe(2)->and($l->json('elements.1.slug'))->toBe($a);

    appel('DELETE', "/moi/liens-courts/$a", [], $hAutre)->assertNotFound();
    appel('DELETE', "/moi/liens-courts/$a", [], $h)->assertNoContent();
    expect(appel('GET', '/moi/liens-courts', [], $h)->json('total'))->toBe(1);
});

// ---- Marque-pages ----------------------------------------------------------------------

it('garde, renomme, filtre et retire des marque-pages', function () {
    [, $h] = membre();
    [, $hAutre] = membre();
    pair('voisine');

    $m = appel('POST', '/moi/marque-pages', ['adresse' => P1, 'titre' => 'Début'], $h)->assertCreated();
    expect(array_keys($m->json()))->toBe(['id', 'bibliotheque', 'adresse', 'titre', 'a_convertir', 'cree_le']);
    expect($m->json())->toMatchArray(['bibliotheque' => 'exemple', 'adresse' => P1, 'titre' => 'Début', 'a_convertir' => false]);

    expect(codes(appel('POST', '/moi/marque-pages', ['adresse' => P1], $h)->assertStatus(409)))->toBe([['ERR_ALREADY_EXISTS', 'adresse']]);
    appel('POST', '/moi/marque-pages', ['adresse' => P1, 'bibliotheque' => 'voisine'], $h)->assertCreated(); // autre bibliothèque : autre page
    appel('POST', '/moi/marque-pages', ['adresse' => P2], $h)->assertCreated();
    appel('POST', '/moi/marque-pages', ['adresse' => '0-w1-s1-v1'], $h)->assertStatus(422);
    appel('POST', '/moi/marque-pages', ['adresse' => '0-w1-s1-v33:1'], $h)->assertNotFound();
    appel('POST', '/moi/marque-pages', ['adresse' => P3, 'bibliotheque' => 'inconnue'], $h)->assertNotFound();

    $liste = appel('GET', '/moi/marque-pages', [], $h)->assertOk();
    expect($liste->json('total'))->toBe(3)->and($liste->json('elements.0.adresse'))->toBe(P2);
    expect(appel('GET', '/moi/marque-pages?bibliotheque=voisine', [], $h)->json('total'))->toBe(1);
    expect(appel('GET', '/moi/marque-pages?livre=0-w1-s1-v1', [], $h)->json('total'))->toBe(3);
    expect(appel('GET', '/moi/marque-pages?livre=0-w1-s1-v2', [], $h)->json('total'))->toBe(0);
    appel('GET', '/moi/marque-pages?livre=0-w1-s1-v1:1', [], $h)->assertStatus(422);

    appel('PATCH', '/moi/marque-pages/'.$m->json('id'), ['titre' => 'Renommé'], $h)->assertOk()->assertJsonPath('titre', 'Renommé');
    appel('PATCH', '/moi/marque-pages/'.$m->json('id'), ['titre' => null], $h)->assertOk()->assertJsonPath('titre', null);
    appel('PATCH', '/moi/marque-pages/'.$m->json('id'), ['titre' => str_repeat('x', 101)], $h)->assertStatus(422);
    appel('PATCH', '/moi/marque-pages/'.$m->json('id'), ['titre' => 'x'], $hAutre)->assertNotFound(); // celui d'un autre : 404, pas 403
    appel('DELETE', '/moi/marque-pages/'.$m->json('id'), [], $hAutre)->assertNotFound();
    appel('DELETE', '/moi/marque-pages/'.$m->json('id'), [], $h)->assertNoContent();
    appel('DELETE', '/moi/marque-pages/'.$m->json('id'), [], $h)->assertNotFound();
});

// ---- Collections -----------------------------------------------------------------------

it('crée, publie, remplit, réordonne et vide une collection', function () {
    [, $h] = membre();
    [, $hAutre] = membre();

    $c = appel('POST', '/moi/collections', ['nom' => 'Mes pages'], $h)->assertCreated();
    expect(array_keys($c->json()))->toBe(['id', 'nom', 'description', 'est_publique', 'masquee', 'nombre_pages', 'cree_le', 'maj_le', 'pages']);
    expect($c->json())->toMatchArray(['nom' => 'Mes pages', 'description' => '', 'est_publique' => false, 'masquee' => false, 'nombre_pages' => 0, 'pages' => []]);
    $id = $c->json('id');
    expect($id)->toBeString();

    appel('POST', "/moi/collections/$id/pages", ['adresse' => P1], $h)->assertOk();
    appel('POST', "/moi/collections/$id/pages", ['adresse' => P2], $h)->assertOk();
    $r = appel('POST', "/moi/collections/$id/pages", ['adresse' => P3, 'position' => 1], $h)->assertOk();
    expect(array_column($r->json('pages'), 'adresse'))->toBe([P3, P1, P2]);
    expect(array_column($r->json('pages'), 'position'))->toBe([1, 2, 3]);
    expect(array_keys($r->json('pages.0')))->toBe(['position', 'bibliotheque', 'adresse', 'masquee', 'a_convertir']);
    expect($r->json('nombre_pages'))->toBe(3);

    expect(codes(appel('POST', "/moi/collections/$id/pages", ['adresse' => P1, 'position' => 9], $h)->assertStatus(422)))->toBe([['ERR_INVALID_PARAMETER', 'position']]);
    appel('POST', "/moi/collections/$id/pages", ['adresse' => '0-w1-s1-v33:1'], $h)->assertNotFound();
    appel('POST', "/moi/collections/$id/pages", ['adresse' => P1], $h)->assertOk(); // une même page peut revenir (règle 8)

    $o = appel('PUT', "/moi/collections/$id/pages", ['pages' => [['adresse' => P2], ['adresse' => P1], ['bibliotheque' => 'exemple', 'adresse' => P3]]], $h)->assertOk();
    expect(array_column($o->json('pages'), 'adresse'))->toBe([P2, P1, P3])->and(array_column($o->json('pages'), 'position'))->toBe([1, 2, 3]);

    $s = appel('DELETE', "/moi/collections/$id/pages/2", [], $h)->assertOk();
    expect(array_column($s->json('pages'), 'adresse'))->toBe([P2, P3])->and(array_column($s->json('pages'), 'position'))->toBe([1, 2]);
    appel('DELETE', "/moi/collections/$id/pages/9", [], $h)->assertNotFound();

    // public : visible du réseau
    expect(appel('GET', '/bibliotheques/exemple/collections')->json('total'))->toBe(0);
    appel('PATCH', "/moi/collections/$id", ['est_publique' => true, 'description' => 'Belle'], $h)->assertOk()->assertJsonPath('est_publique', true)->assertJsonPath('description', 'Belle');
    expect(appel('GET', '/bibliotheques/exemple/collections')->json('total'))->toBe(1);
    expect($this->getJson("/api/v1/collections/$id")->json('pages'))->toHaveCount(2);

    // les autres membres ne la voient pas dans les leurs et ne peuvent pas la toucher
    expect(appel('GET', '/moi/collections', [], $hAutre)->json('total'))->toBe(0);
    foreach ([['GET', ''], ['PATCH', ''], ['DELETE', ''], ['POST', '/pages'], ['PUT', '/pages'], ['DELETE', '/pages/1']] as [$m, $suite]) {
        appel($m, "/moi/collections/$id$suite", ['nom' => 'x', 'adresse' => P1, 'pages' => []], $hAutre)->assertNotFound();
    }

    $liste = appel('GET', '/moi/collections', [], $h)->assertOk();
    expect(array_keys($liste->json('elements.0')))->toBe(['id', 'nom', 'description', 'est_publique', 'masquee', 'nombre_pages', 'cree_le', 'maj_le']);

    appel('DELETE', "/moi/collections/$id", [], $h)->assertNoContent();
    appel('GET', "/moi/collections/$id", [], $h)->assertNotFound();
    expect(CollectionPage::count())->toBe(0);
});

it('valide les champs d\'une collection', function () {
    [, $h] = membre();
    $r = appel('POST', '/moi/collections', ['nom' => '', 'description' => str_repeat('x', 1001), 'est_publique' => 'oui'], $h)->assertStatus(422);
    expect(codes($r))->toBe([['ERR_INVALID_PARAMETER', 'nom'], ['ERR_INVALID_PARAMETER', 'description'], ['ERR_INVALID_PARAMETER', 'est_publique']]);
    $id = appel('POST', '/moi/collections', ['nom' => 'ok'], $h)->json('id');
    appel('PATCH', "/moi/collections/$id", [], $h)->assertStatus(422);
});

it('marque une page de collection contenant un texte banni, sans la montrer au public', function () {
    [, $h] = membre();
    $id = appel('POST', '/moi/collections', ['nom' => 'C', 'est_publique' => true], $h)->json('id');
    appel('POST', "/moi/collections/$id/pages", ['adresse' => P1], $h);
    appel('POST', "/moi/collections/$id/pages", ['adresse' => P2], $h);
    TexteBanni::bannir(trim(substr(textePage(P2), 400, 25)));

    $moi = appel('GET', "/moi/collections/$id", [], $h)->json();
    expect(array_column($moi['pages'], 'masquee'))->toBe([false, true])->and($moi['nombre_pages'])->toBe(2);
    $public = $this->getJson("/api/v1/collections/$id")->json();
    expect(array_column($public['pages'], 'adresse'))->toBe([P1])->and($public['nombre_pages'])->toBe(1);
});

// ---- Annotations -----------------------------------------------------------------------

it('annote, modifie et supprime une annotation', function () {
    [, $h] = membre();
    [, $hAutre] = membre();

    $a = appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'Bonjour', 'est_publique' => false], $h)->assertCreated();
    expect($a->json())->toMatchArray(['bibliotheque' => 'exemple', 'adresse' => P1, 'contenu' => 'Bonjour', 'est_publique' => false, 'masquee' => false, 'a_convertir' => false, 'est_a_moi' => true]);
    $id = $a->json('id');

    appel('PATCH', "/moi/annotations/$id", ['contenu' => 'Modifié', 'est_publique' => true], $h)->assertOk()->assertJsonPath('contenu', 'Modifié')->assertJsonPath('est_publique', true);
    appel('PATCH', "/moi/annotations/$id", [], $h)->assertStatus(422);
    appel('PATCH', "/moi/annotations/$id", ['contenu' => str_repeat('x', 2001)], $h)->assertStatus(422);
    appel('PATCH', "/moi/annotations/$id", ['contenu' => 'x'], $hAutre)->assertNotFound();

    expect(codes(appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => str_repeat('x', 2001), 'est_publique' => true], $h)->assertStatus(422)))->toBe([['ERR_INVALID_PARAMETER', 'contenu']]);
    appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => str_repeat('é', 2000), 'est_publique' => true], $h)->assertCreated();
    appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'x'], $h)->assertStatus(422); // est_publique obligatoire
    appel('POST', '/moi/annotations', ['adresse' => '0-w1-s1-v33:1', 'contenu' => 'x', 'est_publique' => true], $h)->assertNotFound();

    expect(appel('GET', '/moi/annotations', [], $h)->json('total'))->toBe(2);
    appel('DELETE', "/moi/annotations/$id", [], $hAutre)->assertNotFound();
    appel('DELETE', "/moi/annotations/$id", [], $h)->assertNoContent();
    expect(appel('GET', '/moi/annotations', [], $h)->json('total'))->toBe(1);
});

// ---- Signalements ----------------------------------------------------------------------

it('signale un contenu public : visiteur, membre, doublon', function () {
    [$auteur, $hAuteur] = membre();
    [, $h] = membre();
    $publique = appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'x', 'est_publique' => true], $hAuteur)->json('id');
    $privee = appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'x', 'est_publique' => false], $hAuteur)->json('id');
    $collection = appel('POST', '/moi/collections', ['nom' => 'C', 'est_publique' => true], $hAuteur)->json('id');
    $lien = appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P1]])->json('slug');

    $v = appel('POST', '/signalements', ['cible' => ['type' => 'annotation', 'id' => $publique], 'motif' => 'Propos insultants.'])->assertCreated();
    expect(array_keys($v->json()))->toBe(['id', 'cible', 'motif', 'statut', 'cree_le']);
    expect($v->json())->toMatchArray(['cible' => ['type' => 'annotation', 'id' => $publique], 'motif' => 'Propos insultants.', 'statut' => 'en_attente']);

    $m1 = appel('POST', '/signalements', ['cible' => ['type' => 'collection', 'id' => $collection], 'motif' => 'm'], $h)->assertCreated();
    $m2 = appel('POST', '/signalements', ['cible' => ['type' => 'collection', 'id' => $collection], 'motif' => 'autre'], $h)->assertOk();
    expect($m2->json('id'))->toBe($m1->json('id'));
    appel('POST', '/signalements', ['cible' => ['type' => 'lien_court', 'id' => $lien], 'motif' => 'm'], $h)->assertCreated();

    // privé, inconnu : 404 ; page : on ne signale jamais une page
    appel('POST', '/signalements', ['cible' => ['type' => 'annotation', 'id' => $privee], 'motif' => 'm'])->assertNotFound();
    appel('POST', '/signalements', ['cible' => ['type' => 'annotation', 'id' => '9999'], 'motif' => 'm'])->assertNotFound();
    appel('POST', '/signalements', ['cible' => ['type' => 'page', 'id' => P1], 'motif' => 'm'])->assertStatus(422);
    $faux = appel('POST', '/signalements', ['cible' => ['type' => 'annotation', 'id' => $publique], 'motif' => ''])->assertStatus(422);
    expect(codes($faux))->toBe([['ERR_INVALID_PARAMETER', 'motif']]);
    appel('POST', '/signalements', ['cible' => ['type' => 'annotation', 'id' => $publique], 'motif' => str_repeat('x', 501)])->assertStatus(422);

    $mes = appel('GET', '/moi/signalements', [], $h)->assertOk();
    expect($mes->json('total'))->toBe(2)->and($mes->json('elements.0.cible.type'))->toBe('lien_court');
});

// ---- Historique, votes, export, import -------------------------------------------------

it('efface une recherche ou tout l\'historique, et liste ses votes', function () {
    [, $h] = membre();
    [, $hAutre] = membre();
    foreach (['un', 'deux', 'trois'] as $t) {
        appel('POST', '/recherches', ['texte' => $t, 'mode' => 'exact'], $h)->assertOk();
    }
    $liste = appel('GET', '/moi/recherches?taille=2', [], $h);
    expect($liste->json('total'))->toBe(3)->and($liste->json('elements'))->toHaveCount(2)->and($liste->json('elements.0.texte'))->toBe('trois');

    $id = $liste->json('elements.0.id');
    appel('DELETE', "/moi/recherches/$id", [], $hAutre)->assertNotFound();
    appel('DELETE', "/moi/recherches/$id", [], $h)->assertNoContent();
    appel('DELETE', '/moi/recherches', [], $h)->assertNoContent();
    expect(appel('GET', '/moi/recherches', [], $h)->json('total'))->toBe(0);

    appel('PUT', '/pages/'.P1.'/vote', ['valeur' => -1], $h)->assertOk();
    $v = appel('GET', '/moi/votes', [], $h)->assertOk();
    expect(array_keys($v->json('elements.0')))->toBe(['bibliotheque', 'adresse', 'valeur', 'cree_le']);
    expect($v->json('elements.0'))->toMatchArray(['bibliotheque' => 'exemple', 'adresse' => P1, 'valeur' => -1]);
});

it('refuse lot et taille hors limites sur toutes les listes membre', function () {
    [, $h] = membre();
    foreach (['/moi/marque-pages', '/moi/collections', '/moi/annotations', '/moi/liens-courts', '/moi/signalements', '/moi/recherches', '/moi/votes'] as $u) {
        appel('GET', "$u?taille=51", [], $h)->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'taille');
        appel('GET', "$u?lot=0", [], $h)->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'lot');
    }
});

it('exporte les données au format babel-export/v1 et le réimporte', function () {
    [, $h] = membre(['name' => 'borges', 'email' => 'borges@example.test']);
    appel('POST', '/moi/marque-pages', ['adresse' => P1, 'titre' => 'Début'], $h)->assertCreated();
    $c = appel('POST', '/moi/collections', ['nom' => 'Pub', 'description' => 'D', 'est_publique' => true], $h)->json('id');
    appel('POST', "/moi/collections/$c/pages", ['adresse' => P1], $h);
    appel('POST', "/moi/collections/$c/pages", ['adresse' => P2], $h);
    appel('POST', '/moi/annotations', ['adresse' => P1, 'contenu' => 'Note', 'est_publique' => true], $h);
    appel('PUT', '/pages/'.P1.'/vote', ['valeur' => 1], $h);
    appel('POST', '/recherches', ['texte' => 'ciao', 'mode' => 'exact'], $h);
    appel('POST', '/liens-courts', ['cible' => ['type' => 'collection', 'id' => $c]], $h)->assertCreated();
    appel('POST', '/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => P1]], $h)->assertCreated();

    $r = appel('GET', '/moi/export', [], $h)->assertOk();
    expect($r->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="babel-export-exemple-\d{4}-\d{2}-\d{2}\.json"$/');
    $f = $r->json();
    expect(array_keys($f))->toBe(['format', 'exporte_le', 'bibliotheque', 'profil', 'marque_pages', 'collections', 'annotations', 'votes', 'recherches', 'liens_courts']);
    expect($f['format'])->toBe('babel-export/v1')->and($f['bibliotheque'])->toBe('exemple');
    expect(array_keys($f['profil']))->toBe(['pseudo', 'email', 'cree_le'])->and(json_encode($f))->not->toContain('password');
    expect($f['liens_courts'][0]['cible'])->toBe(['type' => 'collection', 'collection' => 0]);
    expect($f['collections'][0]['pages'])->toBe([['position' => 1, 'bibliotheque' => 'exemple', 'adresse' => P1], ['position' => 2, 'bibliotheque' => 'exemple', 'adresse' => P2]]);

    // le fichier est accepté par l'import, chez un autre membre : tout arrive privé
    [, $h2] = membre();
    $i = appel('POST', '/moi/import', $f, $h2)->assertStatus(202);
    expect($i->json())->toBe(['importes' => ['marque_pages' => 1, 'collections' => 1, 'annotations' => 1], 'fusionnes' => 0, 'a_convertir' => 0]);
    expect(appel('GET', '/moi/collections', [], $h2)->json('elements.0.est_publique'))->toBeFalse();
    expect(appel('GET', '/moi/annotations', [], $h2)->json('elements.0.est_publique'))->toBeFalse();
    expect(appel('GET', '/moi/import', [], $h2)->json())->toBe(['a_convertir' => 0, 'derniere_tentative_le' => null]);

    // réimporter fusionne les marque-pages déjà présents
    expect(appel('POST', '/moi/import', $f, $h2)->json('fusionnes'))->toBe(1);
});

it('refuse un fichier d\'import hors contrat, sans rien importer', function () {
    [, $h] = membre();
    $base = appel('GET', '/moi/export', [], $h)->json();
    $base['marque_pages'] = [['bibliotheque' => 'exemple', 'adresse' => P1, 'titre' => null, 'cree_le' => now()->toIso8601String()], ['bibliotheque' => 'exemple', 'adresse' => 'pas une adresse', 'titre' => null, 'cree_le' => now()->toIso8601String()]];
    $base['format'] = 'babel-export/v2';
    $base['intrus'] = 1;

    $r = appel('POST', '/moi/import', $base, $h)->assertStatus(422);
    $champs = array_column($r->json('erreurs'), 'champ');
    expect($champs)->toContain('format')->toContain('marque_pages[1].adresse')->toContain('intrus')->not->toContain('marque_pages[0].adresse');
    expect(array_unique(array_column($r->json('erreurs'), 'code')))->toBe(['ERR_INVALID_IMPORT']);
    expect(MarquePage::count())->toBe(0);

    $this->call('POST', '/api/v1/app/moi/import', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => $h['Authorization'], 'HTTP_ACCEPT' => 'application/json'], '{pas du json')->assertStatus(422);
    appel('POST', '/moi/import', ['format' => 'babel-export/v1'], $h)->assertStatus(422);
});

it('convertit en tâche de fond les adresses importées d\'une autre bibliothèque', function () {
    pair('voisine');
    $texte = textePage(P3);
    Http::fake(['voisine.test/*' => Http::response(['bibliotheque' => 'voisine', 'elements' => [['adresse' => 'babel-w1-s1-v1:7', 'texte' => $texte, 'erreurs' => null]]])]);
    [, $h] = membre();
    $d = now()->toIso8601String();

    $fichier = [
        'format' => 'babel-export/v1', 'exporte_le' => $d, 'bibliotheque' => 'voisine',
        'profil' => ['pseudo' => 'x', 'email' => 'x@example.test', 'cree_le' => $d],
        'marque_pages' => [['bibliotheque' => 'voisine', 'adresse' => 'babel-w1-s1-v1:7', 'titre' => 'Ailleurs', 'cree_le' => $d]],
        'collections' => [], 'annotations' => [], 'votes' => [], 'recherches' => [], 'liens_courts' => [],
    ];
    $r = appel('POST', '/moi/import', $fichier, $h)->assertStatus(202);
    expect($r->json('a_convertir'))->toBe(1);

    // la tâche a tourné après la réponse : la page est retrouvée ici avec chercher(mode page)
    $m = appel('GET', '/moi/marque-pages', [], $h)->json('elements.0');
    expect($m['a_convertir'])->toBeFalse()->and($m['bibliotheque'])->toBe('exemple')->and($m['adresse'])->toBe(P3)->and($m['titre'])->toBe('Ailleurs');
    $e = appel('GET', '/moi/import', [], $h)->json();
    expect($e['a_convertir'])->toBe(0)->and($e['derniere_tentative_le'])->not->toBeNull();
});

it('garde l\'adresse à convertir quand le pair est injoignable', function () {
    pair('voisine');
    Http::fake(['voisine.test/*' => Http::response('boum', 500)]);
    [, $h] = membre();
    $d = now()->toIso8601String();
    appel('POST', '/moi/import', [
        'format' => 'babel-export/v1', 'exporte_le' => $d, 'bibliotheque' => 'voisine',
        'profil' => ['pseudo' => 'x', 'email' => 'x@example.test', 'cree_le' => $d],
        'marque_pages' => [['bibliotheque' => 'voisine', 'adresse' => P1, 'titre' => null, 'cree_le' => $d]],
        'collections' => [], 'annotations' => [['bibliotheque' => 'voisine', 'adresse' => P1, 'contenu' => 'n', 'est_publique' => true, 'cree_le' => $d, 'maj_le' => $d]],
        'votes' => [], 'recherches' => [], 'liens_courts' => [],
    ], $h)->assertStatus(202)->assertJsonPath('a_convertir', 2);

    expect(appel('GET', '/moi/import', [], $h)->json('a_convertir'))->toBe(2);
    expect(appel('GET', '/moi/marque-pages', [], $h)->json('elements.0.a_convertir'))->toBeTrue();
});

// ---- Bibliothèques distantes -----------------------------------------------------------

it('relève les collections et pages populaires d\'un pair, en retirant ce qui contient un texte banni', function () {
    pair('voisine');
    $banni = trim(substr(textePage(P2), 600, 25));
    TexteBanni::bannir($banni);

    Http::fake(function ($req) {
        $u = $req->url();
        if (str_contains($u, '/collections/7')) {
            return Http::response(['id' => '7', 'nom' => 'Voisine', 'description' => '', 'nombre_pages' => 2, 'maj_le' => '2026-11-20T14:05:00+01:00',
                'pages' => [['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => P1], ['position' => 2, 'bibliotheque' => 'voisine', 'adresse' => P2]]]);
        }
        if (str_contains($u, '/collections')) {
            return Http::response(['lot' => 1, 'taille' => 20, 'total' => 1, 'elements' => [['id' => '7', 'nom' => 'Voisine', 'description' => '', 'nombre_pages' => 2, 'maj_le' => '2026-11-20T14:05:00+01:00']]]);
        }
        if (str_contains($u, '/lectures')) {
            $adresses = $req['adresses'];

            return Http::response(['bibliotheque' => 'voisine', 'elements' => array_map(fn ($a) => ['adresse' => $a, 'texte' => textePage($a), 'erreurs' => null], $adresses)]);
        }
        if (str_contains($u, '/pages-populaires')) {
            return Http::response(['elements' => [['bibliotheque' => 'voisine', 'adresse' => P1, 'score' => 9], ['bibliotheque' => 'voisine', 'adresse' => P2, 'score' => 5]]]);
        }

        return Http::response('?', 404);
    });

    $l = appel('GET', '/bibliotheques/voisine/collections?taille=10')->assertOk();
    expect(array_keys($l->json()))->toBe(['lot', 'taille', 'total', 'elements'])->and($l->json('elements.0.id'))->toBe('7');

    $c = appel('GET', '/bibliotheques/voisine/collections/7')->assertOk();
    expect(array_column($c->json('pages'), 'adresse'))->toBe([P1])->and($c->json('nombre_pages'))->toBe(1);

    $p = appel('GET', '/bibliotheques/voisine/pages-populaires')->assertOk();
    expect($p->json('elements'))->toBe([['bibliotheque' => 'voisine', 'adresse' => P1, 'score' => 9]]);

    expect(codes(appel('GET', '/bibliotheques/inconnue/collections')->assertNotFound()))->toBe([['ERR_UNKNOWN_LIBRARY', 'identifiant']]);
    appel('GET', '/bibliotheques/voisine/collections?taille=99')->assertStatus(422);
});

it('sert les collections et pages populaires de la bibliothèque locale par son identifiant', function () {
    [, $h] = membre();
    $c = appel('POST', '/moi/collections', ['nom' => 'Locale', 'est_publique' => true], $h)->json('id');
    appel('PUT', '/pages/'.P1.'/vote', ['valeur' => 1], $h);

    expect(appel('GET', '/bibliotheques/exemple/collections')->json('elements.0.nom'))->toBe('Locale');
    appel('GET', "/bibliotheques/exemple/collections/$c")->assertOk()->assertJsonPath('id', $c);
    appel('GET', '/bibliotheques/exemple/collections/99999')->assertNotFound();
    expect(appel('GET', '/bibliotheques/exemple/pages-populaires')->json('elements.0'))->toBe(['bibliotheque' => 'exemple', 'adresse' => P1, 'score' => 1]);
});

// ---- Divers ----------------------------------------------------------------------------

it('répond au format du contrat à une route inconnue de la porte application', function () {
    appel('GET', '/nimporte-quoi')->assertNotFound()->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
    appel('GET', '/hasard')->assertOk(); // déclaré avant /pages/{adresse}
});

it('applique la limite de débit à la porte application', function () {
    config(['bibliotheque.quota_par_minute' => 2]);
    appel('GET', '/infos')->assertOk();
    appel('GET', '/infos')->assertOk();
    $r = appel('GET', '/infos')->assertStatus(429);
    expect(codes($r))->toBe([['ERR_TOO_MANY_REQUESTS', null]])->and((int) $r->headers->get('Retry-After'))->toBeGreaterThanOrEqual(1);
});

it('compte la route app/liste exactement les 47 routes du contrat', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/app'));
    expect($routes->count())->toBe(47);
});
