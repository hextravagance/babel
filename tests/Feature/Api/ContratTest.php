<?php

use App\Models\Bibliotheque;
use App\Models\LienCourt;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\Contrat;

/*
 * Conformité au contrat, lue dans openapi.yaml (à la racine du dépôt) et non recopiée :
 * - les routes /api/v1 sont exactement les opérations du contrat ;
 * - chaque opération est appelée pour de vrai, et chaque réponse est confrontée au schéma que le contrat
 *   fixe pour son statut (champs obligatoires, champs en trop, types, motifs, bornes, formats).
 */

beforeEach(function () {
    config([
        'babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=',
        'bibliotheque.identifiant' => 'exemple',
        'bibliotheque.nom' => "La bibliothèque d'exemple",
        'bibliotheque.description' => 'Une bibliothèque de démonstration.',
        'bibliotheque.application_web' => 'http://localhost:4200',
        'bibliotheque.jeton_reseau' => 'jeton-reseau-de-test',
        'bibliotheque.inscriptions_ouvertes' => true,
        'bibliotheque.temps_reel' => null,
        'bibliotheque.quota_par_minute' => 10000,
    ]);
    app()->forgetInstance(Moteur::class);
});

it('a exactement les routes du contrat sous /api/v1', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/'))
        ->flatMap(fn ($r) => collect($r->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => $m.' '.substr($r->uri(), strlen('api/v1'))))
        ->sort()->values()->all();

    $operations = collect(Contrat::operations())->sort()->values()->all();

    expect($operations)->toHaveCount(55);
    expect(array_values(array_diff($operations, $routes)))->toBe([], 'opérations du contrat sans route');
    expect(array_values(array_diff($routes, $operations)))->toBe([], 'routes hors contrat');
});

it('répond à chaque opération du contrat dans la forme qu\'il fixe', function () {
    $couvertes = [];

    /** Appelle une opération et confronte la réponse au contrat. */
    $appel = function (string $operation, string $url, array $corps = [], array $entetes = [], ?int $attendu = null) use (&$couvertes): TestResponse {
        [$methode] = explode(' ', $operation, 2);
        app('auth')->forgetGuards();
        $reponse = test()->json($methode, '/api/v1'.$url, $corps, $entetes);

        if ($attendu !== null) {
            expect($reponse->status())->toBe($attendu, "$operation $url : ".$reponse->getContent());
        }
        $ecarts = Contrat::ecarts($operation, $reponse->status(), $reponse->getContent());
        expect($ecarts)->toBe([], "$operation $url ({$reponse->status()}) hors contrat");
        $couvertes[$operation] = true;

        return $reponse;
    };

    $p1 = '0-w1-s1-v1:1';
    $p2 = '0-w1-s1-v1:2';
    $jeton = fn (User $u) => ['Authorization' => 'Bearer '.$u->createToken('contrat')->plainTextToken];

    // Un pair, simulé : sa porte réseau répond dans le contrat
    Bibliotheque::create(['identifiant' => 'voisine', 'nom' => 'La voisine', 'url' => 'http://voisine.test', 'etat' => 'en_ligne']);
    Http::fake(function ($requete) {
        $u = $requete->url();

        return match (true) {
            str_contains($u, '/collections/7') => Http::response(['id' => '7', 'nom' => 'Voisine', 'description' => '', 'nombre_pages' => 1, 'maj_le' => '2026-11-20T14:05:00+01:00', 'pages' => [['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1']]]),
            str_contains($u, '/collections') => Http::response(['lot' => 1, 'taille' => 20, 'total' => 1, 'elements' => [['id' => '7', 'nom' => 'Voisine', 'description' => '', 'nombre_pages' => 1, 'maj_le' => '2026-11-20T14:05:00+01:00']]]),
            str_contains($u, '/pages-populaires') => Http::response(['elements' => [['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'score' => 3]]]),
            str_contains($u, '/recherches') => Http::response(['bibliotheque' => 'voisine', 'texte_normalise' => 'bonjour', 'mode' => 'exact', 'adresse' => 'babel-w2-s3-v17:204']),
            str_contains($u, '/pages/') => Http::response(['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'texte' => str_repeat('a', 3200)]),
            default => Http::response('?', 404),
        };
    });

    // ---- Porte réseau ---------------------------------------------------------------------

    $appel('GET /identite', '/identite', attendu: 200);
    $appel('GET /pages/{adresse}', "/pages/$p1", attendu: 200);
    $appel('GET /pages/{adresse}', '/pages/0-w1-s1-v33:1', attendu: 404);
    $appel('GET /pages/{adresse}', '/pages/ABC-w9-s1-v1:1', attendu: 422);
    $appel('POST /lectures', '/lectures', ['adresses' => [$p1, '0-w1-s1-v33:1']], attendu: 200);
    $appel('POST /lectures', '/lectures', ['adresses' => []], attendu: 422);
    $appel('POST /recherches', '/recherches', ['texte' => "Où est passé l'été ?", 'mode' => 'exact'], attendu: 200);
    $appel('POST /recherches', '/recherches', ['texte' => '?!', 'mode' => 'exact'], attendu: 422);

    // ---- Comptes ----------------------------------------------------------------------------

    $session = $appel('POST /app/auth/inscription', '/app/auth/inscription', ['pseudo' => 'borges', 'email' => 'borges@example.test', 'mot_de_passe' => 'motdepasse'], attendu: 201);
    $h = ['Authorization' => 'Bearer '.$session->json('jeton')];
    $appel('POST /app/auth/inscription', '/app/auth/inscription', ['pseudo' => 'x', 'email' => 'borges@example.test', 'mot_de_passe' => 'motdepasse'], attendu: 409);
    $appel('POST /app/auth/inscription', '/app/auth/inscription', ['pseudo' => '', 'email' => 'pas-un-email', 'mot_de_passe' => 'court'], attendu: 422);
    $appel('POST /app/auth/connexion', '/app/auth/connexion', ['email' => 'borges@example.test', 'mot_de_passe' => 'motdepasse'], attendu: 200);
    $appel('POST /app/auth/connexion', '/app/auth/connexion', ['email' => 'borges@example.test', 'mot_de_passe' => 'faux'], attendu: 401);
    $appel('GET /app/moi', '/app/moi', [], $h, 200);
    $appel('GET /app/moi', '/app/moi', attendu: 401);
    $appel('PATCH /app/moi', '/app/moi', ['pseudo' => 'jorge'], $h, 200);

    // ---- Bibliothèque et réseau -------------------------------------------------------------

    $appel('GET /app/infos', '/app/infos', attendu: 200);
    $appel('GET /app/bibliotheques', '/app/bibliotheques', attendu: 200);

    // ---- Collections du membre --------------------------------------------------------------

    $c = $appel('POST /app/moi/collections', '/app/moi/collections', ['nom' => 'Premières pages', 'est_publique' => true], $h, 201)->json('id');
    $appel('POST /app/moi/collections/{id}/pages', "/app/moi/collections/$c/pages", ['adresse' => $p1], $h, 200);
    $appel('POST /app/moi/collections/{id}/pages', "/app/moi/collections/$c/pages", ['adresse' => $p2, 'position' => 1], $h, 200);
    $appel('POST /app/moi/collections/{id}/pages', "/app/moi/collections/$c/pages", ['adresse' => '0-w1-s1-v33:1'], $h, 404);
    $appel('PUT /app/moi/collections/{id}/pages', "/app/moi/collections/$c/pages", ['pages' => [['adresse' => $p1], ['adresse' => $p2]]], $h, 200);
    $appel('GET /app/moi/collections', '/app/moi/collections', [], $h, 200);
    $appel('GET /app/moi/collections/{id}', "/app/moi/collections/$c", [], $h, 200);
    $appel('GET /app/moi/collections/{id}', '/app/moi/collections/99999', [], $h, 404);
    $appel('PATCH /app/moi/collections/{id}', "/app/moi/collections/$c", ['description' => 'Le tout début.'], $h, 200);

    // Découverte, maintenant qu'une collection publique existe
    $appel('GET /collections', '/collections', attendu: 200);
    $appel('GET /collections', '/collections?taille=99', attendu: 422);
    $appel('GET /collections/{id}', "/collections/$c", attendu: 200);
    $appel('GET /collections/{id}', '/collections/99999', attendu: 404);
    $appel('GET /app/bibliotheques/{identifiant}/collections', '/app/bibliotheques/exemple/collections', attendu: 200);
    $appel('GET /app/bibliotheques/{identifiant}/collections', '/app/bibliotheques/voisine/collections', attendu: 200);
    $appel('GET /app/bibliotheques/{identifiant}/collections', '/app/bibliotheques/inconnue/collections', attendu: 404);
    $appel('GET /app/bibliotheques/{identifiant}/collections/{id}', "/app/bibliotheques/exemple/collections/$c", attendu: 200);
    $appel('GET /app/bibliotheques/{identifiant}/collections/{id}', '/app/bibliotheques/voisine/collections/7', attendu: 200);

    // ---- Lecture, votes, marque-pages, annotations ------------------------------------------

    $appel('GET /app/hasard', '/app/hasard', attendu: 200);
    $appel('PUT /app/pages/{adresse}/vote', "/app/pages/$p1/vote", ['valeur' => 1], $h, 200);
    $m = $appel('POST /app/moi/marque-pages', '/app/moi/marque-pages', ['adresse' => $p1, 'titre' => 'Le tout début'], $h, 201)->json('id');
    $appel('POST /app/moi/marque-pages', '/app/moi/marque-pages', ['adresse' => $p1], $h, 409);
    $a = $appel('POST /app/moi/annotations', '/app/moi/annotations', ['adresse' => $p1, 'contenu' => 'La toute première page.', 'est_publique' => true], $h, 201)->json('id');
    $appel('GET /app/pages/{adresse}', "/app/pages/$p1", [], $h, 200);
    $appel('GET /app/pages/{adresse}', "/app/pages/$p1?bibliotheque=voisine", attendu: 200);
    $appel('GET /app/pages/{adresse}', '/app/pages/0-w1-s1-v33:1', attendu: 404);
    $appel('GET /app/pages/{adresse}', '/app/pages/ABC-w9-s1-v1:1', attendu: 422);
    $appel('GET /pages-populaires', '/pages-populaires', attendu: 200);
    $appel('GET /app/bibliotheques/{identifiant}/pages-populaires', '/app/bibliotheques/exemple/pages-populaires', attendu: 200);
    $appel('GET /app/bibliotheques/{identifiant}/pages-populaires', '/app/bibliotheques/voisine/pages-populaires', attendu: 200);
    $appel('GET /app/moi/votes', '/app/moi/votes', [], $h, 200);
    $appel('DELETE /app/pages/{adresse}/vote', "/app/pages/$p1/vote", [], $h, 200);
    $appel('GET /app/moi/marque-pages', '/app/moi/marque-pages', [], $h, 200);
    $appel('PATCH /app/moi/marque-pages/{id}', "/app/moi/marque-pages/$m", ['titre' => null], $h, 200);
    $appel('GET /app/moi/annotations', '/app/moi/annotations', [], $h, 200);
    $appel('PATCH /app/moi/annotations/{id}', "/app/moi/annotations/$a", ['contenu' => 'Modifiée.'], $h, 200);

    // ---- Recherche ----------------------------------------------------------------------------

    $appel('POST /app/recherches', '/app/recherches', ['texte' => 'bonjour', 'mode' => 'bruit'], $h, 200);
    $appel('POST /app/recherches', '/app/recherches', ['texte' => 'x', 'mode' => 'Exact'], attendu: 422);
    $id = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';
    $appel('POST /app/recherches-reseau', '/app/recherches-reseau', ['identifiant' => $id, 'texte' => 'Bonjour !', 'mode' => 'exact'], $h, 202);
    $appel('POST /app/recherches-reseau', '/app/recherches-reseau', ['identifiant' => $id, 'texte' => 'x', 'mode' => 'exact'], attendu: 409);
    $appel('GET /app/recherches-reseau/{identifiant}', "/app/recherches-reseau/$id", attendu: 200);
    $appel('GET /app/recherches-reseau/{identifiant}', '/app/recherches-reseau/aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', attendu: 404);
    $r = $appel('GET /app/moi/recherches', '/app/moi/recherches', [], $h, 200)->json('elements.0.id');
    $appel('DELETE /app/moi/recherches/{id}', "/app/moi/recherches/$r", [], $h, 204);
    $appel('DELETE /app/moi/recherches', '/app/moi/recherches', [], $h, 204);

    // ---- Liens courts et signalements --------------------------------------------------------

    $page = $appel('POST /app/liens-courts', '/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => $p1], 'passage' => substr(app(Moteur::class)->lire($p1), 5, 6)], $h, 201)->json('slug');
    $livre = $appel('POST /app/liens-courts', '/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1']], attendu: 201)->json('slug');
    $col = $appel('POST /app/liens-courts', '/app/liens-courts', ['cible' => ['type' => 'collection', 'id' => $c]], $h, 201)->json('slug');
    $appel('POST /app/liens-courts', '/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => $p1], 'passage' => 'zzzzzzzzzzzzzzzzzzzzzz'], attendu: 422);
    $appel('GET /app/liens-courts/{slug}', "/app/liens-courts/$page", attendu: 200);
    $appel('GET /app/liens-courts/{slug}', "/app/liens-courts/$livre", attendu: 200);
    $appel('GET /app/liens-courts/{slug}', "/app/liens-courts/$col", attendu: 200);
    $appel('GET /app/liens-courts/{slug}', '/app/liens-courts/inconnu1', attendu: 404);
    LienCourt::query()->where('slug', $livre)->update(['expire_le' => now()->subMinute()]);
    $appel('GET /app/liens-courts/{slug}', "/app/liens-courts/$livre", attendu: 410);
    $appel('GET /app/moi/liens-courts', '/app/moi/liens-courts', [], $h, 200);

    $appel('POST /app/signalements', '/app/signalements', ['cible' => ['type' => 'annotation', 'id' => $a], 'motif' => 'Propos insultants.'], $h, 201);
    $appel('POST /app/signalements', '/app/signalements', ['cible' => ['type' => 'annotation', 'id' => $a], 'motif' => 'Encore.'], $h, 200);
    $appel('POST /app/signalements', '/app/signalements', ['cible' => ['type' => 'collection', 'id' => '99999'], 'motif' => 'm'], attendu: 404);
    $appel('GET /app/moi/signalements', '/app/moi/signalements', [], $h, 200);

    // ---- Textes bannis (jeton réseau) ---------------------------------------------------------

    TexteBanni::bannir('ou est passe l ete', 'Exemple de démonstration.');
    $appel('GET /textes-bannis', '/textes-bannis', [], ['Authorization' => 'Bearer jeton-reseau-de-test'], 200);
    $appel('GET /textes-bannis', '/textes-bannis', attendu: 401);

    // ---- Export et import ---------------------------------------------------------------------

    $export = $appel('GET /app/moi/export', '/app/moi/export', [], $h, 200)->json();
    $autre = User::factory()->create();
    $appel('POST /app/moi/import', '/app/moi/import', $export, $jeton($autre), 202);
    $appel('POST /app/moi/import', '/app/moi/import', ['format' => 'babel-export/v2'], $jeton($autre), 422);
    $appel('GET /app/moi/import', '/app/moi/import', [], $jeton($autre), 200);

    // ---- Suppressions -------------------------------------------------------------------------

    $appel('DELETE /app/moi/liens-courts/{slug}', "/app/moi/liens-courts/$page", [], $h, 204);
    $appel('DELETE /app/moi/collections/{id}/pages/{position}', "/app/moi/collections/$c/pages/1", [], $h, 200);
    $appel('DELETE /app/moi/annotations/{id}', "/app/moi/annotations/$a", [], $h, 204);
    $appel('DELETE /app/moi/marque-pages/{id}', "/app/moi/marque-pages/$m", [], $h, 204);
    $appel('DELETE /app/moi/collections/{id}', "/app/moi/collections/$c", [], $h, 204);
    $appel('POST /app/auth/deconnexion', '/app/auth/deconnexion', [], $h, 204);
    $appel('POST /app/auth/deconnexion', '/app/auth/deconnexion', [], $h, 401);

    $partant = User::factory()->create(['password' => 'motdepasse']);
    $appel('DELETE /app/moi', '/app/moi', ['mot_de_passe' => 'motdepasse'], $jeton($partant), 204);

    // ---- Pairs injoignables ou occupés, et limite de débit -----------------------------------

    // Http::fake s'ajoute aux règles déjà posées : on repart d'un client neuf à chaque scénario
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['voisine.test/*' => Http::response('boum', 500)]);
    $appel('GET /app/bibliotheques/{identifiant}/collections', '/app/bibliotheques/voisine/collections', attendu: 502);
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['voisine.test/*' => Http::response(['erreurs' => []], 429, ['Retry-After' => '30'])]);
    $appel('GET /app/pages/{adresse}', "/app/pages/$p1?bibliotheque=voisine", attendu: 503);

    config(['bibliotheque.quota_par_minute' => 1]);
    $statut = 0;
    for ($i = 0; $i < 3 && $statut !== 429; $i++) {
        $statut = $appel('GET /identite', '/identite')->status();
    }
    expect($statut)->toBe(429);

    // ---- Toutes les opérations ont été appelées ----------------------------------------------

    expect(array_values(array_diff(Contrat::operations(), array_keys($couvertes))))->toBe([], 'opérations jamais vérifiées');
});

it('repère vraiment un écart au contrat (le vérificateur ne passe pas à vide)', function () {
    $bonne = ['identifiant' => 'exemple', 'nom' => 'N', 'description' => '', 'empreinte_cle' => str_repeat('a', 64), 'algorithme' => 'babel-moteur/v1', 'contrat' => '1.1.0', 'application_web' => null];
    expect(Contrat::ecarts('GET /identite', 200, json_encode($bonne)))->toBe([]);

    $ecarts = fn (array $corps, int $statut = 200) => Contrat::ecarts('GET /identite', $statut, json_encode($corps));

    expect($ecarts(array_diff_key($bonne, ['nom' => 1])))->toContain('$ : champ obligatoire absent « nom »');
    expect($ecarts($bonne + ['intrus' => 1]))->toContain('$ : champ non prévu par le contrat « intrus »');
    expect($ecarts(['contrat' => 1] + $bonne))->not->toBe([]);
    expect($ecarts(['empreinte_cle' => 'ABC'] + $bonne))->not->toBe([]);
    expect($ecarts(['algorithme' => 'autre'] + $bonne))->not->toBe([]);
    expect($ecarts(['application_web' => 'pas une url'] + $bonne))->not->toBe([]);
    expect($ecarts($bonne, 418))->toHaveCount(1);
    expect(Contrat::ecarts('GET /pages/{adresse}', 404, '{"erreurs":[{"code":"ERR_INCONNU","champ":null,"message":"x"}]}'))->not->toBe([]);
    expect(Contrat::ecarts('DELETE /app/moi', 204, '{"x":1}'))->not->toBe([]);
});