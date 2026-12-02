<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as CompteSocialite;

/*
 * Tuto OAuth, partie 1 : la connexion GitHub (Socialite). GitHub est simulé : aucun appel réseau.
 */

function compteGithub(array $profil = []): CompteSocialite
{
    return (new CompteSocialite)->map($profil + [
        'id' => '583231',
        'nickname' => 'lucie',
        'name' => 'Lucie Martin',
        'email' => 'lucie@example.org',
        'avatar' => 'https://avatars.githubusercontent.com/u/583231?v=4',
    ]);
}

function githubRepond(CompteSocialite|Throwable $reponse): void
{
    $driver = Mockery::mock();
    $reponse instanceof Throwable
        ? $driver->shouldReceive('user')->andThrow($reponse)
        : $driver->shouldReceive('user')->andReturn($reponse);
    Socialite::shouldReceive('driver')->with('github')->andReturn($driver);
}

beforeEach(function () {
    config(['services.github' => [
        'client_id' => 'id-de-test',
        'client_secret' => 'secret-de-test',
        'redirect' => 'http://localhost:8000/auth/github/callback',
    ]]);
});

it('envoie le navigateur chez GitHub avec client_id, redirect_uri, scope et state', function () {
    $r = $this->get('/auth/github/redirect')->assertRedirect();

    $url = $r->headers->get('Location');
    expect($url)->toStartWith('https://github.com/login/oauth/authorize?');
    parse_str(parse_url($url, PHP_URL_QUERY), $q);
    expect($q['client_id'])->toBe('id-de-test')
        ->and($q['redirect_uri'])->toBe('http://localhost:8000/auth/github/callback')
        ->and($q['scope'])->toBe('user:email')
        ->and($q['response_type'])->toBe('code')
        ->and(strlen($q['state']))->toBe(40);
    // le state est rangé dans la session pour le retour
    expect(session('state'))->toBe($q['state']);
});

it('refuse un retour falsifié : state inventé, retour à la connexion avec un message', function () {
    $this->get('/auth/github/callback?code=abc&state=invente')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('github');
    $this->assertGuest();
});

it('crée un nouveau membre vérifié et ouvre sa session', function () {
    githubRepond(compteGithub());

    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
    $user = User::firstWhere('github_id', '583231');
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Lucie Martin')
        ->and($user->email)->toBe('lucie@example.org')
        ->and($user->avatar)->toBe('https://avatars.githubusercontent.com/u/583231?v=4')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->password)->not->toBeEmpty();
    expect(auth()->id())->toBe($user->id);
});

it('utilise le pseudo GitHub quand le profil n\'a pas de nom', function () {
    githubRepond(compteGithub(['name' => null]));
    $this->get('/auth/github/callback');
    expect(User::firstWhere('github_id', '583231')->name)->toBe('lucie');
});

it('reconnaît un membre déjà venu par GitHub sans créer de doublon', function () {
    githubRepond(compteGithub());
    $this->get('/auth/github/callback');
    auth()->logout();

    // même identifiant GitHub, mais l'email a changé chez GitHub : c'est l'identifiant qui compte
    githubRepond(compteGithub(['email' => 'nouvelle@example.org']));
    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));

    expect(User::count())->toBe(1);
    expect(User::first()->email)->toBe('lucie@example.org');
});

it('relie un compte par mot de passe dont l\'email est vérifié, sans rien lui retirer', function () {
    $existant = User::factory()->create(['email' => 'lucie@example.org', 'name' => 'Lucie (site)']);
    $motDePasse = $existant->password;
    githubRepond(compteGithub());

    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));

    expect(User::count())->toBe(1);
    $user = $existant->refresh();
    expect($user->github_id)->toBe('583231')->and($user->name)->toBe('Lucie (site)')->and($user->password)->toBe($motDePasse);
    expect(auth()->id())->toBe($existant->id);
});

it('ne se raccroche pas à un compte jamais confirmé : il est supprimé et recréé', function () {
    $piege = User::factory()->unverified()->create(['email' => 'lucie@example.org', 'name' => 'Pirate']);
    githubRepond(compteGithub());

    $this->get('/auth/github/callback')->assertRedirect(route('dashboard'));

    expect(User::find($piege->id))->toBeNull();
    $user = User::firstWhere('email', 'lucie@example.org');
    expect($user->name)->toBe('Lucie Martin')->and($user->github_id)->toBe('583231')->and($user->hasVerifiedEmail())->toBeTrue();
    expect(auth()->id())->toBe($user->id);
});

it('refuse un compte GitHub sans email vérifié', function () {
    githubRepond(compteGithub(['email' => null]));

    $this->get('/auth/github/callback')->assertRedirect(route('login'))->assertSessionHasErrors('github');

    $this->assertGuest();
    expect(User::whereNotNull('github_id')->count())->toBe(0);
});

it('renvoie à la connexion quand GitHub échoue, sans montrer le détail', function () {
    githubRepond(new RuntimeException('secret interne de la pile'));

    $r = $this->get('/auth/github/callback')->assertRedirect(route('login'))->assertSessionHasErrors('github');

    expect(session('errors')->first('github'))->toBe("La connexion avec GitHub n'a pas abouti.")->not->toContain('secret interne');
    $this->assertGuest();
});

it('affiche le bouton « Continuer avec GitHub » sur la connexion et l\'inscription', function () {
    foreach (['/login', '/register'] as $page) {
        $this->get($page)->assertOk()->assertSee('Continuer avec GitHub')->assertSee(route('github.redirect'));
    }
});

it('affiche l\'erreur de connexion GitHub sur la page de connexion', function () {
    githubRepond(new RuntimeException('boum'));

    $this->followingRedirects()->get('/auth/github/callback')
        ->assertOk()
        ->assertSee("La connexion avec GitHub n'a pas abouti.");
});
it('garde github_id et avatar hors de $fillable : personne ne peut les glisser dans un formulaire', function () {
    $user = new User(['name' => 'x', 'email' => 'x@example.org', 'password' => 'secret123', 'github_id' => '1', 'avatar' => 'http://x']);
    expect($user->github_id)->toBeNull()->and($user->avatar)->toBeNull();
});
