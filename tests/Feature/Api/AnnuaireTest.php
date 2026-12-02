<?php

use App\Models\Bibliotheque;
use App\Services\Babel\Annuaire;
use App\Services\Babel\PairClient;
use App\Support\Babel\Tls;
use Database\Seeders\BabelSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/*
 * L'annuaire du réseau : s'annoncer (POST /annonce), relire les pairs (GET /pairs), tenir la table à jour.
 */

const ANNUAIRE = 'https://annuaire.test/babel';
const SECRET = 'babel_secret-de-test-0123456789';

beforeEach(function () {
    config([
        'bibliotheque.identifiant' => 'nico-babel',
        'bibliotheque.annuaire' => ANNUAIRE,
        'bibliotheque.secret_annonce' => SECRET,
        'bibliotheque.url_publique' => 'https://xxxx.ngrok-free.app/',
    ]);
});

function reponseAnnuaire(array $pairs = [], array $plus = []): array
{
    return $plus + [
        'bibliotheque' => ['identifiant' => 'nico-babel', 'nom' => 'La Bibliothèque de Nicolas', 'url' => 'https://xxxx.ngrok-free.app', 'empreinte_cle' => str_repeat('a', 64), 'contrat' => '1.1.0', 'en_ligne' => true, 'derniere_annonce_le' => '2026-12-02T14:15:00Z'],
        'pairs' => $pairs,
        'annonce_suivante_s' => 300,
        'avertissements' => [],
    ];
}

function pairAnnuaire(string $id, bool $enLigne = true, ?string $empreinte = null): array
{
    return ['identifiant' => $id, 'nom' => "Babel $id", 'url' => "https://$id.ngrok-free.app", 'empreinte_cle' => $empreinte ?? str_repeat('b', 64), 'contrat' => '1.1.0', 'en_ligne' => $enLigne, 'derniere_annonce_le' => '2026-12-02T14:13:12Z'];
}

it('s\'annonce avec le secret en Bearer et l\'URL publique sans barre finale', function () {
    Http::fake([ANNUAIRE.'/*' => Http::response(reponseAnnuaire())]);

    $this->artisan('babel:annoncer')->expectsOutputToContain('Annonce réussie')->assertSuccessful();

    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && $r->url() === ANNUAIRE.'/api/v1/annonce'
        && $r->hasHeader('Authorization', 'Bearer '.SECRET)
        && $r['url'] === 'https://xxxx.ngrok-free.app');
});

it('enregistre les pairs de l\'annuaire, en ligne ou non, et ignore sa propre bibliothèque', function () {
    Http::fake([ANNUAIRE.'/*' => Http::response(reponseAnnuaire([
        pairAnnuaire('babel-nord'),
        pairAnnuaire('babel-sud', enLigne: false),
        pairAnnuaire('nico-babel'), // nous : jamais notre propre pair
    ]))]);

    $this->artisan('babel:annoncer')->assertSuccessful();

    expect(Bibliotheque::pluck('identifiant')->sort()->values()->all())->toBe(['babel-nord', 'babel-sud']);
    $nord = Bibliotheque::firstWhere('identifiant', 'babel-nord');
    expect($nord->url)->toBe('https://babel-nord.ngrok-free.app')->and($nord->etat)->toBe('en_ligne')->and($nord->nom)->toBe('Babel babel-nord')
        ->and($nord->empreinte_cle)->toBe(str_repeat('b', 64))->and($nord->dernier_contact_le)->not->toBeNull();
    expect(Bibliotheque::firstWhere('identifiant', 'babel-sud')->etat)->toBe('hors_ligne');
});

it('met à jour l\'URL d\'un pair (ngrok gratuit change à chaque redémarrage) sans doublon', function () {
    Http::fake([ANNUAIRE.'/*' => Http::sequence()
        ->push(reponseAnnuaire([pairAnnuaire('babel-nord')]))
        ->push(reponseAnnuaire([['url' => 'https://nouveau.ngrok-free.app'] + pairAnnuaire('babel-nord')]))]);

    $this->artisan('babel:annoncer')->assertSuccessful();
    $this->artisan('babel:annoncer')->assertSuccessful();

    expect(Bibliotheque::count())->toBe(1)->and(Bibliotheque::first()->url)->toBe('https://nouveau.ngrok-free.app');
});

it('date le changement d\'empreinte de clé d\'un pair (A9)', function () {
    Http::fake([ANNUAIRE.'/*' => Http::sequence()
        ->push(reponseAnnuaire([pairAnnuaire('babel-nord', empreinte: str_repeat('1', 64))]))
        ->push(reponseAnnuaire([pairAnnuaire('babel-nord', empreinte: str_repeat('1', 64))]))
        ->push(reponseAnnuaire([pairAnnuaire('babel-nord', empreinte: str_repeat('2', 64))]))]);

    $this->artisan('babel:annoncer');
    $this->artisan('babel:annoncer');
    expect(Bibliotheque::first()->cle_changee_le)->toBeNull(); // première lecture et clé stable : rien à signaler

    $this->artisan('babel:annoncer');
    expect(Bibliotheque::first()->cle_changee_le)->not->toBeNull()->and(Bibliotheque::first()->empreinte_cle)->toBe(str_repeat('2', 64));
});

it('remet un pair en ligne et à zéro échec quand l\'annuaire le dit en ligne', function () {
    Bibliotheque::create(['identifiant' => 'babel-nord', 'nom' => 'Nord', 'url' => 'https://babel-nord.ngrok-free.app', 'etat' => 'hors_ligne', 'echecs' => 3]);
    Http::fake([ANNUAIRE.'/*' => Http::response(reponseAnnuaire([pairAnnuaire('babel-nord')]))]);

    $this->artisan('babel:annoncer');

    expect(Bibliotheque::first())->etat->toBe('en_ligne')->echecs->toBe(0);
});

it('passe hors ligne un pair qui a disparu de l\'annuaire', function () {
    Bibliotheque::create(['identifiant' => 'disparu', 'nom' => 'Disparu', 'url' => 'https://disparu.ngrok-free.app', 'etat' => 'en_ligne']);
    Http::fake([ANNUAIRE.'/*' => Http::response(reponseAnnuaire([pairAnnuaire('babel-nord')]))]);

    $this->artisan('babel:annoncer');

    expect(Bibliotheque::firstWhere('identifiant', 'disparu')->etat)->toBe('hors_ligne');
});

it('affiche les avertissements de contrat sans échouer', function () {
    Http::fake([ANNUAIRE.'/*' => Http::response(reponseAnnuaire([], ['avertissements' => ['description absente de GET /identite']]))]);

    $this->artisan('babel:annoncer')->expectsOutputToContain('description absente de GET /identite')->assertSuccessful();
});

it('explique chaque erreur de l\'annuaire en français, sans jamais afficher le secret', function () {
    $cas = [
        [401, 'ERR_INVALID_ANNOUNCE_SECRET', 'BABEL_SECRET_ANNONCE'],
        [422, 'ERR_INVALID_PARAMETER', 'ngrok'],
        [409, 'ERR_ALREADY_EXISTS', 'déjà celle d\'une autre'],
        [502, 'ERR_PEER_UNREACHABLE', 'https://xxxx.ngrok-free.app/api/v1/identite'],
        [422, 'ERR_IDENTITY_MISMATCH', 'BABEL_IDENTIFIANT'],
        [429, 'ERR_TOO_MANY_REQUESTS', 'Plus de 12 annonces'],
    ];

    $reponse = null;
    Http::fake(function () use (&$reponse) {
        return $reponse;
    });

    foreach ($cas as [$statut, $code, $attendu]) {
        $reponse = Http::response(['erreurs' => [['code' => $code, 'champ' => null, 'message' => 'x']]], $statut, $statut === 429 ? ['Retry-After' => '30'] : []);

        $this->artisan('babel:annoncer')->expectsOutputToContain($attendu)->assertFailed();
    }
    expect(Bibliotheque::count())->toBe(0);
});

it('ne laisse jamais le secret dans une exception', function () {
    Http::fake([ANNUAIRE.'/*' => Http::response('boum', 500)]);

    try {
        app(Annuaire::class)->annoncer();
    } catch (RuntimeException $e) {
        expect($e->getMessage())->not->toContain(SECRET)->toContain('500');
    }
});

it('échoue proprement sans secret, sans annuaire ou sans URL publique, sans rien envoyer', function () {
    Http::fake();

    config(['bibliotheque.secret_annonce' => '']);
    $this->artisan('babel:annoncer')->expectsOutputToContain('BABEL_SECRET_ANNONCE')->assertFailed();

    config(['bibliotheque.secret_annonce' => SECRET, 'bibliotheque.annuaire' => null]);
    $this->artisan('babel:annoncer')->expectsOutputToContain('BABEL_ANNUAIRE')->assertFailed();

    config(['bibliotheque.annuaire' => ANNUAIRE, 'bibliotheque.url_publique' => '']);
    $this->artisan('babel:annoncer')->expectsOutputToContain('URL publique')->assertFailed();

    Http::assertNothingSent();
});

it('échoue proprement quand l\'annuaire est injoignable ou répond hors contrat', function () {
    $reponse = null;
    Http::fake(function () use (&$reponse) {
        return $reponse;
    });

    $reponse = Http::failedConnection();
    $this->artisan('babel:annoncer')->expectsOutputToContain('injoignable')->assertFailed();

    $reponse = Http::response(['pairs' => 'pas une liste']);
    $this->artisan('babel:annoncer')->expectsOutputToContain('hors contrat')->assertFailed();
});

it('relit seulement la liste des pairs avec --pairs (GET, sans annonce)', function () {
    Http::fake([ANNUAIRE.'/*' => Http::response(['pairs' => [pairAnnuaire('babel-nord')]])]);

    $this->artisan('babel:annoncer --pairs')->expectsOutputToContain('1 bibliothèque')->assertSuccessful();

    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === ANNUAIRE.'/api/v1/pairs' && $r->hasHeader('Authorization', 'Bearer '.SECRET));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/annonce'));
    expect(Bibliotheque::count())->toBe(1);
});

it('est planifiée toutes les 5 minutes sans chevauchement', function () {
    $evenement = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command, 'babel:annoncer'));

    expect($evenement)->not->toBeNull()->and($evenement->expression)->toBe('*/5 * * * *')->and($evenement->withoutOverlapping)->toBeTrue();
});

it('envoie ngrok-skip-browser-warning aux pairs (la page d\'avertissement de ngrok gratuit)', function () {
    $pair = Bibliotheque::create(['identifiant' => 'babel-nord', 'nom' => 'Nord', 'url' => 'https://babel-nord.ngrok-free.app', 'etat' => 'en_ligne']);
    Http::fake(['babel-nord.ngrok-free.app/*' => Http::response(['bibliotheque' => 'babel-nord', 'identifiant' => 'babel-nord'])]);

    app(PairClient::class)->get($pair, '/identite');

    Http::assertSent(fn ($r) => $r->hasHeader('ngrok-skip-browser-warning', '1'));
});

it('applique la limite de débit par appelant derrière le tunnel local (ngrok)', function () {
    config(['bibliotheque.quota_par_minute' => 1]);
    // ngrok tourne sur cette machine : ses requêtes arrivent de 127.0.0.1 et X-Forwarded-For porte le vrai appelant
    $viaNgrok = fn (string $xff) => $this->call('GET', '/api/v1/identite', [], [], [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => $xff, 'HTTP_ACCEPT' => 'application/json']);

    $viaNgrok('203.0.113.7')->assertOk();
    // un autre appelant derrière le même tunnel a son propre quota...
    $viaNgrok('203.0.113.8')->assertOk();
    // ...et le premier, lui, a épuisé le sien
    $viaNgrok('203.0.113.7')->assertStatus(429);
});

it('ne laisse personne inventer son adresse pour contourner la limite de débit', function () {
    config(['bibliotheque.quota_par_minute' => 1]);
    $appel = fn (string $direct, string $xff) => $this->call('GET', '/api/v1/identite', [], [], [], ['REMOTE_ADDR' => $direct, 'HTTP_X_FORWARDED_FOR' => $xff, 'HTTP_ACCEPT' => 'application/json']);

    // Via ngrok : l'adresse inventée par le client est à gauche, celle que ngrok a vue est ajoutée à droite.
    // Changer la partie inventée ne donne pas un quota neuf.
    $appel('127.0.0.1', '203.0.113.7')->assertOk();
    $appel('127.0.0.1', '198.51.100.1, 203.0.113.7')->assertStatus(429);
    $appel('127.0.0.1', '198.51.100.2, 203.0.113.7')->assertStatus(429);

    // Sans passer par le tunnel local : X-Forwarded-For est ignoré, c'est l'adresse réelle qui compte.
    $appel('10.0.0.1', '192.0.2.1')->assertOk();
    $appel('10.0.0.1', '192.0.2.2')->assertStatus(429);
    $appel('10.0.0.1', '192.0.2.3')->assertStatus(429);
});
it('crée de quoi passer le testeur : une collection publique, sans doublon', function () {
    $this->seed(BabelSeeder::class);
    $this->seed(BabelSeeder::class);

    $r = $this->getJson('/api/v1/collections')->assertOk();
    expect($r->json('total'))->toBe(1)->and($r->json('elements.0.nombre_pages'))->toBe(3);
    $this->getJson('/api/v1/collections/'.$r->json('elements.0.id'))->assertOk()->assertJsonPath('pages.0.bibliotheque', 'nico-babel');
});

it('utilise le bundle de certificats configuré, seulement s\'il existe', function () {
    config(['bibliotheque.ca_bundle' => __FILE__]);
    expect(Tls::options())->toBe(['verify' => __FILE__]);

    config(['bibliotheque.ca_bundle' => 'C:\\introuvable\\ca.crt']);
    expect(Tls::options())->toBe([]);

    config(['bibliotheque.ca_bundle' => null]);
    expect(Tls::options())->toBe([]);
});

it('explique le défaut de certificats TLS (cURL error 60) et indique BABEL_CA_BUNDLE', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate problem: unable to get local issuer certificate'));

    $this->artisan('babel:annoncer')->expectsOutputToContain('BABEL_CA_BUNDLE')->assertFailed();
});
