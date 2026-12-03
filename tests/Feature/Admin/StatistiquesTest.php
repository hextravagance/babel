<?php

use App\Filament\Widgets\ActiviteBibliotheque;
use App\Filament\Widgets\PagesLesPlusPartagees;
use App\Filament\Widgets\StatistiquesBibliotheque;
use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Signalement;
use App\Models\User;
use App\Services\Babel\Statistiques;
use Babel\Moteur\Moteur;
use Filament\Facades\Filament;
use Livewire\Livewire;

/*
 * A11 : les statistiques du back-office (comptes, membres actifs, pages lues, recherches,
 * signalements, pages les plus partagées).
 */

beforeEach(function () {
    config([
        'babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=',
        'bibliotheque.identifiant' => 'exemple',
    ]);
    app()->forgetInstance(Moteur::class);

    $this->admin = User::factory()->admin()->create();
    Filament::setCurrentPanel('admin');
});

it('compte les comptes : administrateurs, suspendus, nouveaux', function () {
    User::factory()->count(3)->create();
    User::factory()->create(['suspendu_le' => now()]);
    User::factory()->create(['created_at' => now()->subDays(60)]);

    expect(app(Statistiques::class)->comptes())->toBe(['total' => 6, 'admins' => 1, 'suspendus' => 1, 'nouveaux' => 5]);
});

it('tient pour actif un membre qui s\'est servi de son compte ces 30 derniers jours, pas un suspendu', function () {
    $parJeton = User::factory()->create();
    $parJeton->createToken('app')->accessToken->forceFill(['last_used_at' => now()->subDays(2)])->save();

    $vieuxJeton = User::factory()->create();
    $vieuxJeton->createToken('app')->accessToken->forceFill(['last_used_at' => now()->subDays(45)])->save();

    $auteur = User::factory()->create();
    MarquePage::create(['user_id' => $auteur->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:1')->id]);

    $suspendu = User::factory()->create(['suspendu_le' => now()]);
    $suspendu->createToken('app')->accessToken->forceFill(['last_used_at' => now()])->save();

    User::factory()->create(); // jamais revenu

    expect(app(Statistiques::class)->membresActifs())->toBe(2);
});

it('lit l\'activité jour par jour, les jours vides à zéro', function () {
    ActiviteJour::compter('pages_lues', 7);
    ActiviteJour::compter('recherches', 2);
    ActiviteJour::create(['jour' => now()->subDays(3)->toDateString(), 'pages_lues' => 4, 'recherches' => 1]);
    ActiviteJour::create(['jour' => now()->subDays(40)->toDateString(), 'pages_lues' => 100, 'recherches' => 100]);

    $activite = app(Statistiques::class)->activite(7);

    expect($activite)->toHaveCount(7)
        ->and(array_key_last($activite))->toBe(now()->toDateString())
        ->and(end($activite))->toBe(['pages_lues' => 7, 'recherches' => 2])
        ->and($activite[now()->subDays(3)->toDateString()])->toBe(['pages_lues' => 4, 'recherches' => 1])
        ->and($activite[now()->subDays(1)->toDateString()])->toBe(['pages_lues' => 0, 'recherches' => 0]);
    expect(app(Statistiques::class)->totaux())->toBe(['pages_lues' => 111, 'recherches' => 103]);
});

it('classe les pages les plus partagées : liens courts visibles et collections publiques', function () {
    $membre = User::factory()->create();
    $populaire = Adresse::enregistrer('exemple', '0-w1-s1-v1:1');
    $moyenne = Adresse::enregistrer('voisine', '0-w1-s1-v1:2');
    $cachee = Adresse::enregistrer('exemple', '0-w1-s1-v1:3');
    $privee = Adresse::enregistrer('exemple', '0-w1-s1-v1:4');

    $publique = Collection::create(['user_id' => $membre->id, 'nom' => 'Publique', 'publique' => true]);
    $perso = Collection::create(['user_id' => $membre->id, 'nom' => 'Perso', 'publique' => false]);
    CollectionPage::create(['collection_id' => $publique->id, 'position' => 1, 'adresse_id' => $populaire->id]);
    CollectionPage::create(['collection_id' => $publique->id, 'position' => 2, 'adresse_id' => $moyenne->id]);
    CollectionPage::create(['collection_id' => $perso->id, 'position' => 1, 'adresse_id' => $privee->id]);
    LienCourt::create(['slug' => 'lien1', 'adresse_id' => $populaire->id, 'visites' => 12]);
    LienCourt::create(['slug' => 'lien2', 'adresse_id' => $populaire->id, 'visites' => 3]);
    LienCourt::create(['slug' => 'lien3', 'adresse_id' => $cachee->id])->forceFill(['masque_le' => now()])->save();

    $pages = app(Statistiques::class)->pagesLesPlusPartagees()->get();

    expect($pages->pluck('id')->all())->toBe([$populaire->id, $moyenne->id]);
    expect([(int) $pages[0]->liens_count, (int) $pages[0]->collections_count, (int) $pages[0]->visites])->toBe([2, 1, 15]);

    Livewire::actingAs($this->admin)->test(PagesLesPlusPartagees::class)
        ->assertCanSeeTableRecords([$populaire, $moyenne], inOrder: true)
        ->assertCanNotSeeTableRecords([$cachee, $privee])
        ->assertSee('chez voisine');
});

it('montre les statistiques sur le tableau de bord', function () {
    $membre = User::factory()->create();
    $annotation = Annotation::create(['user_id' => $membre->id, 'adresse_id' => Adresse::enregistrer('exemple', '0-w1-s1-v1:1')->id, 'contenu' => 'x', 'est_publique' => true]);
    Signalement::create(['annotation_id' => $annotation->id, 'motif' => 'spam', 'statut' => 'en_attente']);
    ActiviteJour::compter('pages_lues', 42);

    $this->actingAs($this->admin)->get('/admin')->assertOk()
        ->assertSeeLivewire(StatistiquesBibliotheque::class)
        ->assertSeeLivewire(ActiviteBibliotheque::class)
        ->assertSeeLivewire(PagesLesPlusPartagees::class);

    Livewire::test(StatistiquesBibliotheque::class)
        ->assertSee('Membres actifs')
        ->assertSee('Signalements à traiter')
        ->assertSee('42');
});
