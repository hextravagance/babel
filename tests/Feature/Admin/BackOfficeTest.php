<?php

use App\Filament\Pages\Reglages;
use App\Filament\Resources\Comptes\Pages\ManageComptes;
use App\Filament\Resources\Signalements\Pages\ManageSignalements;
use App\Filament\Resources\TextesBannis\Pages\ManageTextesBannis;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\User;
use Babel\Moteur\Moteur;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * Le back-office Babel (Filament, /admin, réservé à l'administrateur) : comptes (A2), signalements (A4),
 * textes bannis (A6, A7) et réglages (A8).
 */

beforeEach(function () {
    config([
        'babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=',
        'bibliotheque.identifiant' => 'exemple',
        'bibliotheque.jeton_reseau' => 'jeton-reseau-de-test',
    ]);
    app()->forgetInstance(Moteur::class);

    $this->admin = User::factory()->admin()->create();
    Filament::setCurrentPanel('admin');
});

it('ouvre le back-office à l\'administrateur seul : c\'est son rôle qui compte, pas son email', function () {
    $membre = User::factory()->create(['email' => 'admin@cineclub.test']);

    $this->actingAs($membre)->get('/admin/comptes')->assertForbidden();

    foreach (['/admin', '/admin/comptes', '/admin/signalements', '/admin/textes-bannis', '/admin/reglages'] as $page) {
        $this->actingAs($this->admin)->get($page)->assertOk();
    }
});

// ---- Comptes (A2) ----------------------------------------------------------------------

it('suspend un compte : il ne se connecte plus et ses sessions sont fermées', function () {
    $membre = User::factory()->create(['password' => 'motdepasse']);
    $jeton = $membre->createToken('app')->plainTextToken;

    $this->actingAs($this->admin);
    Livewire::test(ManageComptes::class)
        ->assertCanSeeTableRecords([$membre])
        ->callAction(TestAction::make('suspendre')->table($membre))
        ->assertNotified('Compte suspendu');

    expect($membre->refresh()->estSuspendu())->toBeTrue()->and($membre->tokens()->count())->toBe(0);

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/app/moi', ['Authorization' => "Bearer $jeton"])->assertUnauthorized();
    $this->postJson('/api/v1/app/auth/connexion', ['email' => $membre->email, 'mot_de_passe' => 'motdepasse'])
        ->assertForbidden()->assertJsonPath('erreurs.0.code', 'ERR_ACCOUNT_SUSPENDED');

    $this->actingAs($this->admin);
    Livewire::test(ManageComptes::class)->callAction(TestAction::make('retablir')->table($membre));
    expect($membre->refresh()->estSuspendu())->toBeFalse();
    $this->postJson('/api/v1/app/auth/connexion', ['email' => $membre->email, 'mot_de_passe' => 'motdepasse'])->assertOk();
});

it('ne propose pas de suspendre l\'administrateur', function () {
    $this->actingAs($this->admin);

    Livewire::test(ManageComptes::class)
        ->assertActionHidden(TestAction::make('suspendre')->table($this->admin));
});

// ---- Signalements (A4) -----------------------------------------------------------------

it('masque une annotation signalée, puis la rétablit', function () {
    $auteur = User::factory()->create();
    $annotation = Annotation::create(['user_id' => $auteur->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:1')->id, 'contenu' => 'Propos déplacés', 'est_publique' => true]);
    $s1 = Signalement::create(['annotation_id' => $annotation->id, 'motif' => 'Insultant']);
    $s2 = Signalement::create(['annotation_id' => $annotation->id, 'motif' => 'Aussi']);

    $this->actingAs($this->admin);
    Livewire::test(ManageSignalements::class)
        ->assertCanSeeTableRecords([$s1, $s2])
        ->callAction(TestAction::make('masquer')->table($s1))
        ->assertNotified('Contenu masqué');

    // Masquer, c'est dater ; le signalement garde qui a décidé, et quand (règle 14)
    expect($annotation->refresh()->masque_le)->not->toBeNull();
    expect($s1->refresh()->statut)->toBe('traite')->and($s2->refresh()->statut)->toBe('traite')
        ->and($s1->traite_par_id)->toBe($this->admin->id)->and($s2->traite_le)->not->toBeNull();

    // Le public ne la voit plus ; on ne peut plus la signaler
    app('auth')->forgetGuards();
    expect($this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->json('annotations'))->toBe([]);

    $this->actingAs($this->admin);
    Livewire::test(ManageSignalements::class)
        ->filterTable('statut', 'traite')
        ->callAction(TestAction::make('retablir')->table($s1));
    expect($annotation->refresh()->masque_le)->toBeNull();
});

it('masque une collection ou un lien court signalé, et rejette un signalement sans toucher au contenu', function () {
    $auteur = User::factory()->create();
    $collection = Collection::create(['user_id' => $auteur->id, 'nom' => 'Publique', 'description' => '', 'publique' => true]);
    $lien = LienCourt::create(['slug' => 'abcd1234', 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:1')->id]);
    $surCollection = Signalement::create(['collection_id' => $collection->id, 'motif' => 'm']);
    $surLien = Signalement::create(['lien_court_id' => $lien->id, 'motif' => 'm']);
    $rejete = Signalement::create(['collection_id' => $collection->id, 'motif' => 'faux']);

    $this->actingAs($this->admin);
    Livewire::test(ManageSignalements::class)->callAction(TestAction::make('rejeter')->table($rejete));
    expect($rejete->refresh()->statut)->toBe('rejete')->and($rejete->traite_par_id)->toBe($this->admin->id)
        ->and($collection->refresh()->masque_le)->toBeNull();

    Livewire::test(ManageSignalements::class)->callAction(TestAction::make('masquer')->table($surCollection));
    Livewire::test(ManageSignalements::class)->callAction(TestAction::make('masquer')->table($surLien));

    expect($collection->refresh()->masque_le)->not->toBeNull()->and($lien->refresh()->masque_le)->not->toBeNull();
    $this->getJson('/api/v1/collections/'.$collection->id)->assertNotFound();
    $this->getJson('/api/v1/app/liens-courts/abcd1234')->assertNotFound();
});

// ---- Textes bannis (A6, A7) -----------------------------------------------------------

it('bannit un texte normalisé, appliqué et publié au réseau', function () {
    $this->actingAs($this->admin);
    Livewire::test(ManageTextesBannis::class)
        ->callAction('create', data: ['texte' => "  Où est passé l'Été ?  ", 'motif' => 'Démonstration'])
        ->assertHasNoFormErrors();

    $texte = TexteBanni::first();
    expect($texte->texte)->toBe('ou est passe l ete')
        ->and($texte->empreinte)->toBe(hash('sha256', 'ou est passe l ete'))
        ->and([$texte->estDIci(), $texte->statut, $texte->motif])->toBe([true, 'applique', 'Démonstration'])
        ->and($texte->decide_le)->not->toBeNull();

    $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer jeton-reseau-de-test'])
        ->assertOk()->assertJsonPath('elements.0.texte', 'ou est passe l ete');
});

it('refuse un texte vide une fois normalisé, ou déjà banni', function () {
    TexteBanni::bannir('bonjour');
    $this->actingAs($this->admin);

    Livewire::test(ManageTextesBannis::class)->callAction('create', data: ['texte' => '?!'])->assertHasFormErrors(['texte']);
    Livewire::test(ManageTextesBannis::class)->callAction('create', data: ['texte' => 'BONJOUR !'])->assertHasFormErrors(['texte']);
    expect(TexteBanni::count())->toBe(1);
});

it('lève un bannissement : il disparaît de la liste publiée au réseau', function () {
    $texte = TexteBanni::bannir('ou est passe l ete');
    $this->actingAs($this->admin);

    Livewire::test(ManageTextesBannis::class)->callAction(TestAction::make('lever')->table($texte));

    expect($texte->refresh()->statut)->toBe('rejete')->and($texte->decide_le)->not->toBeNull();
    $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer jeton-reseau-de-test'])->assertJsonPath('elements', []);
});

it('relève les textes bannis des pairs (proposés), puis l\'administrateur décide de les appliquer', function () {
    $voisine = Bibliotheque::create(['identifiant' => 'voisine', 'nom' => 'Voisine', 'url' => 'http://voisine.test', 'etat' => 'en_ligne']);
    Bibliotheque::create(['identifiant' => 'eteinte', 'nom' => 'Éteinte', 'url' => 'http://eteinte.test', 'etat' => 'en_ligne']);
    Http::fake([
        'voisine.test/*' => Http::response(['elements' => [
            ['texte' => 'texte de la voisine', 'empreinte' => hash('sha256', 'texte de la voisine'), 'motif' => 'spam', 'banni_le' => '2026-11-20T14:05:00+01:00'],
            ['texte' => 'Pas Normalisé', 'empreinte' => hash('sha256', 'Pas Normalisé'), 'motif' => null, 'banni_le' => '2026-11-20T14:05:00+01:00'],
            ['texte' => 'empreinte fausse', 'empreinte' => str_repeat('0', 64), 'motif' => null, 'banni_le' => '2026-11-20T14:05:00+01:00'],
        ]]),
        'eteinte.test/*' => Http::response('boum', 500),
    ]);

    $this->actingAs($this->admin);
    Livewire::test(ManageTextesBannis::class)->callAction('relever')->assertNotified('Relève terminée');

    Http::assertSent(fn ($r) => str_contains($r->url(), 'voisine.test/api/v1/textes-bannis') && $r->hasHeader('Authorization', 'Bearer jeton-reseau-de-test'));
    $releve = TexteBanni::sole();
    expect([$releve->texte, $releve->origine_id, $releve->statut, $releve->motif, $releve->decide_le])->toBe(['texte de la voisine', $voisine->id, 'propose', 'spam', null]);

    // Un texte relevé chez un pair n'est jamais republié, même appliqué chez nous
    Livewire::test(ManageTextesBannis::class)->callAction(TestAction::make('appliquer')->table($releve));
    expect($releve->refresh()->statut)->toBe('applique')->and($releve->decide_le)->not->toBeNull();
    $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer jeton-reseau-de-test'])->assertJsonPath('elements', []);

    // Relever deux fois n'ajoute pas de doublon
    Livewire::test(ManageTextesBannis::class)->callAction('relever');
    expect(TexteBanni::count())->toBe(1);
});

// ---- Réglages (A8) ---------------------------------------------------------------------

it('change le nom, la description et ferme les inscriptions', function () {
    $this->actingAs($this->admin);
    Livewire::test(Reglages::class)
        ->fillForm([
            'nom' => 'La Bibliothèque de Nicolas',
            'description' => 'Toutes les pages possibles.',
            'application_web' => '',
            'inscriptions_ouvertes' => false,
            'duree_lien_visiteur_jours' => 7,
        ])
        ->call('enregistrer')
        ->assertHasNoFormErrors()
        ->assertNotified('Réglages enregistrés');

    $this->getJson('/api/v1/identite')->assertJsonPath('nom', 'La Bibliothèque de Nicolas')->assertJsonPath('description', 'Toutes les pages possibles.')->assertJsonPath('application_web', null);
    $this->getJson('/api/v1/app/infos')->assertJsonPath('inscriptions_ouvertes', false)->assertJsonPath('limites.duree_lien_visiteur_jours', 7);
    $this->postJson('/api/v1/app/auth/inscription', ['pseudo' => 'x', 'email' => 'x@example.test', 'mot_de_passe' => 'motdepasse'])
        ->assertForbidden()->assertJsonPath('erreurs.0.code', 'ERR_REGISTRATION_CLOSED');
});

it('refuse des réglages invalides', function () {
    $this->actingAs($this->admin);
    Livewire::test(Reglages::class)
        ->fillForm(['nom' => '', 'application_web' => 'pas une url', 'duree_lien_visiteur_jours' => 0])
        ->call('enregistrer')
        ->assertHasFormErrors(['nom', 'application_web', 'duree_lien_visiteur_jours']);
});
