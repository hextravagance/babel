<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as CompteSocialite;

/*
 * Tuto OAuth, partie 2 (côté Laravel) : le front sur localhost:4200 réutilise la session du site.
 */

const FRONT = 'http://localhost:4200';

function githubFront(?string $email = 'lucie@example.org'): void
{
    $compte = (new CompteSocialite)->map(['id' => '583231', 'nickname' => 'lucie', 'name' => 'Lucie Martin', 'email' => $email, 'avatar' => 'https://avatars.githubusercontent.com/u/583231?v=4']);
    $driver = Mockery::mock();
    $driver->shouldReceive('user')->andReturn($compte);
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);
}

beforeEach(function () {
    config(['app.frontend_url' => FRONT, 'sanctum.stateful' => ['localhost:4200']]);
});

it('revient chez le front après GitHub quand la connexion en est partie (?front=1)', function () {
    githubFront();

    $this->get('/auth/github/redirect?front=1');
    expect(session('depuis_front'))->toBeTrue();

    $this->get('/auth/github/callback')->assertRedirect(FRONT);
    $this->assertAuthenticated();
    expect(session()->has('depuis_front'))->toBeFalse(); // pull() l'a retiré
});

it('revient sur le dashboard du site quand la connexion part du site', function () {
    githubFront();

    $this->get('/auth/github/redirect');
    expect(session('depuis_front'))->toBeFalse();

    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));
});

it('efface la trace d\'une tentative précédente depuis le front', function () {
    $this->get('/auth/github/redirect?front=1');
    $this->get('/auth/github/redirect'); // puis depuis le site
    githubFront();

    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));
});

it('renvoie l\'erreur au front, dans l\'adresse, quand GitHub échoue', function () {
    $this->get('/auth/github/redirect?front=1');

    $r = $this->get('/auth/github/callback?code=abc&state=invente')->assertRedirect();

    expect($r->headers->get('Location'))->toStartWith(FRONT.'/#/connexion?erreur=')
        ->and(urldecode($r->headers->get('Location')))->toContain("La connexion avec GitHub n'a pas abouti.");
    $this->assertGuest();
});

it('renvoie l\'erreur d\'email au front', function () {
    githubFront(email: null);
    $this->get('/auth/github/redirect?front=1');

    $r = $this->get('/auth/github/callback')->assertRedirect();

    expect(urldecode($r->headers->get('Location')))->toContain("pas d'adresse email vérifiée");
});

it('ne laisse jamais la requête choisir l\'adresse de retour (pas de redirection ouverte)', function () {
    githubFront();

    $this->get('/auth/github/redirect?front=1&retour=https://evil.example&redirect=https://evil.example&next=https://evil.example');
    $r = $this->get('/auth/github/callback')->assertRedirect(FRONT);

    expect($r->headers->get('Location'))->not->toContain('evil');
});

it('lit la session du site sur l\'API quand la requête vient du front', function () {
    $user = User::factory()->create(['name' => 'Lucie']);

    $this->actingAs($user)
        ->withHeaders(['Origin' => FRONT, 'Referer' => FRONT.'/'])
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('email', $user->email);
});

it('refuse l\'API sans session ni jeton : 401', function () {
    $this->withHeaders(['Origin' => FRONT])->getJson('/api/user')->assertUnauthorized();
    $this->getJson('/api/user')->assertUnauthorized();
});
it('accepte toujours un jeton Sanctum : les deux preuves marchent derrière auth:sanctum', function () {
    $user = User::factory()->create();
    $jeton = $user->createToken('bruno')->plainTextToken;

    $this->withToken($jeton)->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
});

it('autorise les cookies pour l\'origine du front, et pour elle seule (CORS)', function () {
    $this->withHeaders(['Origin' => FRONT])->getJson('/api/user')
        ->assertHeader('Access-Control-Allow-Origin', FRONT)
        ->assertHeader('Access-Control-Allow-Credentials', 'true');

    $mauvaise = $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/user');
    // Le serveur ne nomme jamais que l'origine du front : le navigateur refuse la réponse à toute autre origine\n    expect($mauvaise->headers->get('Access-Control-Allow-Origin'))->toBe(FRONT)->not->toBe('https://evil.example')->not->toBe('*');
});

it('répond au préalable (preflight) du navigateur, y compris pour la déconnexion', function () {
    foreach (['/api/user', '/logout'] as $chemin) {
        $this->call('OPTIONS', $chemin, [], [], [], [
            'HTTP_ORIGIN' => FRONT,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-xsrf-token',
        ])
            ->assertSuccessful()
            ->assertHeader('Access-Control-Allow-Origin', FRONT)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }
});

it('configure le front et Sanctum depuis le .env.example', function () {
    $exemple = file_get_contents(base_path('.env.example'));

    expect($exemple)->toContain('FRONTEND_URL=http://localhost:4200')->toContain('SANCTUM_STATEFUL_DOMAINS=localhost:4200');
    expect(config('app.frontend_url'))->toBe(FRONT);
});
