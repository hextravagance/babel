<?php

use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\TexteBanni;
use App\Models\User;
use App\Models\Vote;
use App\Services\Babel\Normalisateur;
use Babel\Moteur\Moteur;
use Illuminate\Testing\TestResponse;

/*
 * Conformité à openapi.yaml (contrat 1.1.0), porte réseau /api/v1.
 * Les valeurs de référence viennent des exemples du contrat, calculés avec la clé de test A.
 */

const CLE_DE_TEST_A = 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=';
const EMPREINTE_A = 'f85a8e8ae6a8a1ceb96d8884d2d45c00c3cc73c95e1bdf4e5cba35664bb0c637';
const JETON = 'jeton-reseau-de-test';

beforeEach(function () {
    config([
        'babel.cle' => CLE_DE_TEST_A,
        'bibliotheque.identifiant' => 'exemple',
        'bibliotheque.nom' => "La bibliothèque d'exemple",
        'bibliotheque.description' => 'Une bibliothèque de démonstration, avec la clé de test A du moteur.',
        'bibliotheque.application_web' => 'http://localhost:4200',
        'bibliotheque.jeton_reseau' => JETON,
    ]);
    app()->forgetInstance(Moteur::class);
});

function erreurs(TestResponse $r): array
{
    return array_map(fn ($e) => [$e['code'], $e['champ']], $r->json('erreurs'));
}

// --- Normalisation (F3) ---------------------------------------------------------------

it('normalise comme le contrat', function () {
    expect(Normalisateur::normaliser("Où est passé l'été ?"))->toBe('ou est passe l ete');
    expect(Normalisateur::normaliser("Œuvre ÆON çà\nla"))->toBe('oeuvre aeon ca la');
    expect(Normalisateur::normaliser('?!'))->toBe('');
    expect(Normalisateur::normaliser("  a,  b.\t"))->toBe('a, b.');
    // Mode page : on s'arrête à l'étape 3, les espaces de bord restent.
    expect(Normalisateur::normaliserPourPage(' A  é '))->toBe(' a  e ');
});

// --- GET /identite --------------------------------------------------------------------

it('renvoie l\'identité avec l\'empreinte du moteur', function () {
    $this->getJson('/api/v1/identite')
        ->assertOk()
        ->assertExactJson([
            'identifiant' => 'exemple',
            'nom' => "La bibliothèque d'exemple",
            'description' => 'Une bibliothèque de démonstration, avec la clé de test A du moteur.',
            'empreinte_cle' => EMPREINTE_A,
            'algorithme' => 'babel-moteur/v1',
            'contrat' => '1.1.0',
            'application_web' => 'http://localhost:4200',
        ]);
});

it('renvoie application_web à null et description vide quand elles ne sont pas définies', function () {
    config(['bibliotheque.application_web' => null, 'bibliotheque.description' => '']);

    $this->getJson('/api/v1/identite')->assertOk()->assertJsonPath('application_web', null)->assertJsonPath('description', '');
});

// --- GET /pages/{adresse} -------------------------------------------------------------

it('lit la première page comme dans le contrat', function () {
    $r = $this->getJson('/api/v1/pages/0-w1-s1-v1:1')->assertOk();

    expect(array_keys($r->json()))->toBe(['bibliotheque', 'adresse', 'texte']);
    expect($r->json('bibliotheque'))->toBe('exemple');
    expect($r->json('adresse'))->toBe('0-w1-s1-v1:1');
    expect($r->json('texte'))->toStartWith('tnznd.olonj xxqvbefublhfm..ginivakuokuekkewl')->toHaveLength(3200)->toMatch('/^[a-z ,.]{3200}$/');
    expect(hash('sha256', $r->json('texte')))->toBe('702797f9095780ebe8ad4cb569ed98d815fe5d881b16b7004d93b90f4ab3b3a6');
});

it('refuse une adresse mal écrite en 422 avec toutes les erreurs', function () {
    $r = $this->getJson('/api/v1/pages/ABC-w9-s1-v1:1')->assertStatus(422);
    expect(erreurs($r))->toBe([['ERR_INVALID_HEX_CHARS', 'hexagone'], ['ERR_OUT_OF_BOUNDS', 'mur']]);
});

it('refuse une adresse de livre en 422', function () {
    $r = $this->getJson('/api/v1/pages/0-w1-s1-v1')->assertStatus(422);
    expect(erreurs($r))->toBe([['ERR_INVALID_ADDRESS_SYNTAX', 'page']]);
});

it('répond 404 quand l\'adresse est bien écrite mais la page n\'existe pas', function () {
    $r = $this->getJson('/api/v1/pages/0-w1-s1-v33:1')->assertNotFound();
    expect($r->json())->toBe(['erreurs' => [['code' => 'ERR_OUT_OF_BOUNDS', 'champ' => 'volume', 'message' => 'Le volume doit être compris entre 1 et 32.']]]);
});

it('ne corrige pas une adresse (majuscules, espaces) et répond en JSON du contrat', function () {
    $this->getJson('/api/v1/pages/0-W1-s1-v1:1')->assertStatus(422)->assertJsonStructure(['erreurs' => [['code', 'champ', 'message']]]);
    $this->getJson('/api/v1/pages/'.rawurlencode(' 0-w1-s1-v1:1'))->assertStatus(422);
});

it('lit une adresse très longue sans passer par la page 404 HTML de Laravel', function () {
    $adresse = str_repeat('a', 3004).'-w1-s1-v1:1';

    $r = $this->getJson('/api/v1/pages/'.$adresse);
    expect($r->status())->toBeIn([404, 422])->and($r->json('erreurs.0.code'))->toStartWith('ERR_');
});

it('lit une page même si elle contient un texte banni', function () {
    $texte = app(Moteur::class)->lire('0-w1-s1-v1:1');
    TexteBanni::bannir(substr($texte, 10, 30));

    $this->getJson('/api/v1/pages/0-w1-s1-v1:1')->assertOk()->assertJsonPath('texte', $texte);
});

// --- POST /lectures -------------------------------------------------------------------

it('lit plusieurs pages dans l\'ordre, une erreur n\'empêche pas les autres', function () {
    $r = $this->postJson('/api/v1/lectures', ['adresses' => ['0-w1-s1-v1:1', '0-w1-s1-v33:1', 'xx']])->assertOk();

    expect($r->json('bibliotheque'))->toBe('exemple');
    $e = $r->json('elements');
    expect($e)->toHaveCount(3);
    expect($e[0]['adresse'])->toBe('0-w1-s1-v1:1')->and($e[0]['erreurs'])->toBeNull()->and($e[0]['texte'])->toHaveLength(3200);
    expect($e[1])->toBe(['adresse' => '0-w1-s1-v33:1', 'texte' => null, 'erreurs' => [['code' => 'ERR_OUT_OF_BOUNDS', 'champ' => 'volume', 'message' => 'Le volume doit être compris entre 1 et 32.']]]);
    expect($e[2]['texte'])->toBeNull()->and($e[2]['erreurs'])->not->toBeEmpty();
});

it('garde l\'adresse telle quelle dans /lectures (pas de trim)', function () {
    $r = $this->postJson('/api/v1/lectures', ['adresses' => [' 0-w1-s1-v1:1']])->assertOk();
    expect($r->json('elements.0.adresse'))->toBe(' 0-w1-s1-v1:1')->and($r->json('elements.0.texte'))->toBeNull();
});

it('refuse /lectures sans liste, vide, ou de plus de 50 adresses', function () {
    foreach ([[], ['adresses' => []], ['adresses' => 'x'], ['adresses' => array_fill(0, 51, '0-w1-s1-v1:1')], ['adresses' => ['a' => 'b']]] as $corps) {
        $r = $this->postJson('/api/v1/lectures', $corps)->assertStatus(422);
        expect(erreurs($r))->toBe([['ERR_INVALID_PARAMETER', 'adresses']]);
    }
    $this->postJson('/api/v1/lectures', ['adresses' => array_fill(0, 50, '0-w1-s1-v1:1')])->assertOk();
});

// --- POST /recherches -----------------------------------------------------------------

it('cherche l\'exemple du contrat (clé A, mode exact)', function () {
    $r = $this->postJson('/api/v1/recherches', ['texte' => "Où est passé l'été ?", 'mode' => 'exact'])->assertOk();

    expect(array_keys($r->json()))->toBe(['bibliotheque', 'texte_normalise', 'mode', 'adresse']);
    expect($r->json('texte_normalise'))->toBe('ou est passe l ete');
    expect($r->json('mode'))->toBe('exact');
    expect($r->json('adresse'))->toStartWith('43sxzqy307xbxpf7l6hy6ydxcoestni3')->toEndWith('-w2-s1-v16:352');

    // Aller-retour : la page de l'adresse contient bien le texte cherché.
    $page = $this->getJson('/api/v1/pages/'.$r->json('adresse'))->assertOk()->json('texte');
    expect($page)->toStartWith('ou est passe l ete');
});

it('donne toujours la même adresse pour le même texte, y compris en mode bruit', function () {
    $a = $this->postJson('/api/v1/recherches', ['texte' => 'bonjour', 'mode' => 'bruit'])->assertOk()->json();
    $b = $this->postJson('/api/v1/recherches', ['texte' => 'bonjour', 'mode' => 'bruit'])->assertOk()->json();
    expect($a)->toBe($b);

    $page = $this->getJson('/api/v1/pages/'.$a['adresse'])->json('texte');
    expect($page)->toContain('bonjour');
});

it('cherche en mode page : le texte brut de 3 200 caractères redonne son adresse', function () {
    $texte = app(Moteur::class)->lire('0-w1-s1-v1:2');
    $r = $this->postJson('/api/v1/recherches', ['texte' => $texte, 'mode' => 'page'])->assertOk();

    expect($r->json('adresse'))->toBe('0-w1-s1-v1:2');
    expect($r->json('texte_normalise'))->toBe($texte)->toHaveLength(3200);
});

it('ne retire pas les espaces de bord en mode page', function () {
    // Une page qui commence par une espace : TrimStrings la casserait.
    $texte = ' '.substr(app(Moteur::class)->lire('0-w1-s1-v1:1'), 1);
    $r = $this->postJson('/api/v1/recherches', ['texte' => $texte, 'mode' => 'page'])->assertOk();
    expect($r->json('texte_normalise'))->toHaveLength(3200);
});

it('refuse la recherche : mode, texte vide, longueur, une seule erreur dans cet ordre', function () {
    $cas = [
        [['texte' => 'a', 'mode' => 'Exact'], 'ERR_UNKNOWN_MODE', 'mode'],
        [['texte' => 'a'], 'ERR_UNKNOWN_MODE', 'mode'],
        [['texte' => '', 'mode' => 'nimporte'], 'ERR_UNKNOWN_MODE', 'mode'],
        [['texte' => '?!', 'mode' => 'exact'], 'ERR_EMPTY_QUERY', 'texte'],
        [['texte' => '', 'mode' => 'exact'], 'ERR_EMPTY_QUERY', 'texte'],
        [['texte' => null, 'mode' => 'exact'], 'ERR_EMPTY_QUERY', 'texte'],
        [['mode' => 'bruit'], 'ERR_EMPTY_QUERY', 'texte'],
        [['texte' => str_repeat('a', 3201), 'mode' => 'exact'], 'ERR_TEXT_TOO_LONG', 'texte'],
        [['texte' => 'trop court', 'mode' => 'page'], 'ERR_INVALID_PAGE_LENGTH', 'texte'],
    ];
    foreach ($cas as [$corps, $code, $champ]) {
        $r = $this->postJson('/api/v1/recherches', $corps)->assertStatus(422);
        expect(erreurs($r))->toBe([[$code, $champ]]);
    }
});

it('ne laisse jamais sortir ERR_INVALID_ALPHABET', function () {
    foreach (['Ça va très bien… 😀 ÀÉÎÕÜ', "tab\tet\nsaut", '日本語 texte'] as $texte) {
        $r = $this->postJson('/api/v1/recherches', ['texte' => $texte, 'mode' => 'exact']);
        expect(json_encode($r->json()))->not->toContain('ERR_INVALID_ALPHABET');
    }
});

// --- GET /collections et /collections/{id} --------------------------------------------

function collectionPublique(array $attrs = [], array $pages = [], bool $masquee = false): Collection
{
    $c = Collection::create($attrs + [
        'user_id' => User::factory()->create()->id,
        'nom' => 'Les premières pages',
        'description' => 'Le tout début de la bibliothèque.',
        'publique' => true,
    ]);
    if ($masquee) {
        $c->forceFill(['masque_le' => now()])->save();
    }
    foreach ($pages as $i => $adresse) {
        CollectionPage::create(['collection_id' => $c->id, 'position' => $i + 1, 'adresse_id' => Adresse::enregistrer('exemple', $adresse)->id]);
    }

    return $c;
}

it('liste les collections publiques, non masquées, dans la forme du contrat', function () {
    $ancienne = collectionPublique(['nom' => 'Ancienne'], ['0-w1-s1-v1:1']);
    $ancienne->forceFill(['updated_at' => now()->subDay()])->saveQuietly();
    $recente = collectionPublique(['nom' => 'Récente', 'description' => ''], ['0-w1-s1-v1:1', '0-w1-s1-v1:2']);
    collectionPublique(['nom' => 'Privée', 'publique' => false]);
    collectionPublique(['nom' => 'Masquée'], masquee: true);

    $r = $this->getJson('/api/v1/collections')->assertOk();

    expect(array_keys($r->json()))->toBe(['lot', 'taille', 'total', 'elements']);
    expect($r->json('lot'))->toBe(1)->and($r->json('taille'))->toBe(20)->and($r->json('total'))->toBe(2);
    expect(array_column($r->json('elements'), 'nom'))->toBe(['Récente', 'Ancienne']);

    $premier = $r->json('elements.0');
    expect(array_keys($premier))->toBe(['id', 'nom', 'description', 'nombre_pages', 'maj_le']);
    expect($premier['id'])->toBe((string) $recente->id)->toBeString();
    expect($premier['description'])->toBe('')->and($premier['nombre_pages'])->toBe(2);
    expect($premier['maj_le'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');
});

it('découpe les collections en lots', function () {
    foreach (range(1, 3) as $i) {
        collectionPublique(['nom' => "C$i"]);
    }
    $r = $this->getJson('/api/v1/collections?lot=2&taille=2')->assertOk();
    expect($r->json('lot'))->toBe(2)->and($r->json('taille'))->toBe(2)->and($r->json('total'))->toBe(3)->and($r->json('elements'))->toHaveCount(1);
});

it('refuse lot et taille mal écrits ou hors limites, une erreur par champ', function () {
    foreach (['taille=0', 'taille=51', 'taille=abc', 'taille=1.5', 'taille=-1', 'lot=0', 'lot=abc', 'lot=-2', 'taille[]=1'] as $q) {
        $this->getJson("/api/v1/collections?$q")->assertStatus(422)->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER');
    }
    $r = $this->getJson('/api/v1/collections?lot=0&taille=99')->assertStatus(422);
    expect(erreurs($r))->toBe([['ERR_INVALID_PARAMETER', 'lot'], ['ERR_INVALID_PARAMETER', 'taille']]);
});

it('lit une collection avec ses pages dans l\'ordre', function () {
    $c = collectionPublique([], ['0-w1-s1-v1:1', '0-w1-s1-v1:2']);

    $r = $this->getJson("/api/v1/collections/{$c->id}")->assertOk();

    expect(array_keys($r->json()))->toBe(['id', 'nom', 'description', 'nombre_pages', 'maj_le', 'pages']);
    expect($r->json('id'))->toBe((string) $c->id);
    expect($r->json('pages'))->toBe([
        ['position' => 1, 'bibliotheque' => 'exemple', 'adresse' => '0-w1-s1-v1:1'],
        ['position' => 2, 'bibliotheque' => 'exemple', 'adresse' => '0-w1-s1-v1:2'],
    ]);
});

it('répond le même 404 pour une collection privée, masquée, inconnue ou mal écrite', function () {
    $privee = collectionPublique(['publique' => false]);
    $masquee = collectionPublique(masquee: true);

    $reponses = [];
    foreach ([$privee->id, $masquee->id, 99999, 'abc', '1; drop'] as $id) {
        $reponses[] = $this->getJson('/api/v1/collections/'.rawurlencode((string) $id))->assertNotFound()->json();
    }
    expect(array_unique(array_map('json_encode', $reponses)))->toHaveCount(1);
    expect($reponses[0]['erreurs'][0]['code'])->toBe('ERR_NOT_FOUND');
});

it('retire d\'une collection les pages marquées par un texte banni, sans changer les positions', function () {
    $moteur = app(Moteur::class);
    $banni = substr($moteur->lire('0-w1-s1-v1:2'), 100, 25);
    expect(str_contains($moteur->lire('0-w1-s1-v1:1'), $banni))->toBeFalse();
    TexteBanni::bannir(Normalisateur::normaliser($banni) === $banni ? $banni : trim($banni));

    $c = collectionPublique([], ['0-w1-s1-v1:1', '0-w1-s1-v1:2', '0-w1-s1-v1:3']);
    $banni = TexteBanni::first()->texte;
    if (! str_contains($moteur->lire('0-w1-s1-v1:2'), $banni)) {
        $this->markTestSkipped('texte banni non trouvé dans la page');
    }

    $r = $this->getJson("/api/v1/collections/{$c->id}")->assertOk();
    expect(array_column($r->json('pages'), 'position'))->toBe([1, 3]);
    expect($r->json('nombre_pages'))->toBe(2);

    $liste = $this->getJson('/api/v1/collections')->json('elements.0.nombre_pages');
    expect($liste)->toBe(2);
});

// --- GET /pages-populaires ------------------------------------------------------------

it('classe les pages populaires par score décroissant (votes + marque-pages)', function () {
    $u = User::factory()->count(3)->create();
    foreach ($u as $user) {
        Vote::create(['user_id' => $user->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:1')->id, 'valeur' => 1]);
    }
    MarquePage::create(['user_id' => $u[0]->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:1')->id]);
    MarquePage::create(['user_id' => $u[0]->id, 'adresse_id' => Adresse::enregistrer('voisine', '0-w1-s1-v1:2')->id]);
    Vote::create(['user_id' => $u[1]->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:2')->id, 'valeur' => 1]);

    $r = $this->getJson('/api/v1/pages-populaires')->assertOk();

    expect(array_keys($r->json()))->toBe(['elements']);
    expect($r->json('elements'))->toBe([
        ['bibliotheque' => 'exemple', 'adresse' => '0-w1-s1-v1:1', 'score' => 4],
        ['bibliotheque' => 'exemple', 'adresse' => '0-w1-s1-v1:2', 'score' => 1],
        ['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:2', 'score' => 1],
    ]);

    $court = $this->getJson('/api/v1/pages-populaires?taille=1')->assertOk();
    expect($court->json('elements'))->toHaveCount(1);
});

it('renvoie une liste vide sans signal, et refuse une taille invalide', function () {
    $this->getJson('/api/v1/pages-populaires')->assertOk()->assertExactJson(['elements' => []]);
    $this->getJson('/api/v1/pages-populaires?taille=51')->assertStatus(422)->assertJsonPath('erreurs.0.champ', 'taille');
});

it('n\'expose ni votant ni membre dans les pages populaires', function () {
    $u = User::factory()->create(['email' => 'secret@example.test']);
    Vote::create(['user_id' => $u->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:1')->id, 'valeur' => 1]);

    expect($this->getJson('/api/v1/pages-populaires')->getContent())->not->toContain('secret@example.test')->not->toContain('user');
});

// --- GET /textes-bannis ---------------------------------------------------------------

it('exige le jeton réseau : absent, mal formé ou faux, même 401', function () {
    TexteBanni::bannir('ou est passe l ete', 'Exemple de démonstration.');

    $reponses = [
        $this->getJson('/api/v1/textes-bannis'),
        $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer faux']),
        $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Basic '.JETON]),
        $this->getJson('/api/v1/textes-bannis', ['Authorization' => JETON]),
        $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer '.JETON.'x']),
    ];
    foreach ($reponses as $r) {
        $r->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        expect($r->json())->toBe(['erreurs' => [['code' => 'ERR_INVALID_NETWORK_TOKEN', 'champ' => null, 'message' => 'Cette route est réservée aux bibliothèques du réseau.']]]);
        expect($r->headers->get('Cache-Control'))->toContain('no-store');
    }
});

it('reste fermée à tout le monde quand aucun jeton n\'est configuré', function () {
    config(['bibliotheque.jeton_reseau' => null]);
    $this->getJson('/api/v1/textes-bannis')->assertUnauthorized();
    $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer '])->assertUnauthorized();
    $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer null'])->assertUnauthorized();
});

it('relève uniquement nos textes bannis appliqués, avec Cache-Control no-store', function () {
    TexteBanni::bannir('ou est passe l ete', 'Exemple de démonstration.');
    TexteBanni::bannir('sans motif');
    $pair = Bibliotheque::create(['identifiant' => 'voisine', 'nom' => 'Voisine', 'url' => 'http://voisine.test']);
    TexteBanni::bannir('releve chez un pair', null, $pair, 'applique');
    TexteBanni::bannir('levee', null, statut: 'rejete');
    TexteBanni::bannir('en attente', null, statut: 'propose');

    $r = $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer '.JETON])->assertOk();

    expect($r->headers->get('Cache-Control'))->toContain('no-store');
    expect(array_column($r->json('elements'), 'texte'))->toBe(['ou est passe l ete', 'sans motif']);

    $premier = $r->json('elements.0');
    expect(array_keys($premier))->toBe(['texte', 'empreinte', 'motif', 'banni_le']);
    expect($premier['empreinte'])->toBe('91faae8c40f78510e024c03c008bb0761800f1e3fbf168ea48e300d4ba299164');
    expect($premier['empreinte'])->toBe(hash('sha256', $premier['texte']));
    expect($premier['motif'])->toBe('Exemple de démonstration.')->and($r->json('elements.1.motif'))->toBeNull();
});

// --- Limite de débit (A10) ------------------------------------------------------------

it('répond 429 au format du contrat avec Retry-After au-delà du quota', function () {
    config(['bibliotheque.quota_par_minute' => 3]);

    foreach (range(1, 3) as $_) {
        $this->getJson('/api/v1/identite')->assertOk();
    }
    $r = $this->getJson('/api/v1/identite')->assertStatus(429);

    expect((int) $r->headers->get('Retry-After'))->toBeGreaterThanOrEqual(1);
    expect($r->json('erreurs.0.code'))->toBe('ERR_TOO_MANY_REQUESTS');
    expect($r->json('erreurs.0.champ'))->toBeNull();
});

it('accepte au moins 60 requêtes par minute par défaut', function () {
    expect(config('bibliotheque.quota_par_minute'))->toBeGreaterThanOrEqual(60);
});

// --- Erreurs non prévues --------------------------------------------------------------

it('répond en JSON du contrat à une route inconnue ou une mauvaise méthode, sans Accept', function () {
    $r = $this->get('/api/v1/nimporte-quoi')->assertNotFound();
    expect($r->json('erreurs.0.code'))->toBe('ERR_NOT_FOUND');
    $this->post('/api/v1/identite')->assertStatus(405)->assertJsonStructure(['erreurs' => [['code', 'champ', 'message']]]);
});

it('annonce du JSON UTF-8', function () {
    expect($this->getJson('/api/v1/identite')->headers->get('Content-Type'))->toContain('application/json');
});

it('laisse /api/user (session du site) fermé sans connexion', function () {
    $this->getJson('/api/user')->assertUnauthorized();
});
