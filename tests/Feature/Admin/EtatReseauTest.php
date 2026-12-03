<?php

use App\Filament\Resources\Reseau\Pages\ManageReseau;
use App\Filament\Widgets\EtatDuReseau;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\User;
use Babel\Moteur\Moteur;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * A9 : l'état du réseau dans le back-office.
 */

beforeEach(function () {
    config([
        'babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=',
        'bibliotheque.identifiant' => 'exemple',
        'bibliotheque.annuaire' => 'https://annuaire.test/api/v1',
    ]);
    app()->forgetInstance(Moteur::class);

    $this->actingAs(User::factory()->admin()->create());
    Filament::setCurrentPanel('admin');
});

function pairDuReseau(array $champs = []): Bibliotheque
{
    return Bibliotheque::create([
        'identifiant' => 'voisine',
        'nom' => 'La Voisine',
        'url' => 'https://voisine.test',
        'etat' => 'en_ligne',
        'empreinte_cle' => str_repeat('a', 64),
        ...$champs,
    ]);
}

it('liste les pairs, jamais notre propre bibliothèque, avec leurs adresses retenues', function () {
    $voisine = pairDuReseau();
    $eteinte = pairDuReseau(['identifiant' => 'eteinte', 'nom' => 'Éteinte', 'url' => 'https://eteinte.test', 'etat' => 'hors_ligne', 'echecs' => 3]);
    Adresse::enregistrer('voisine', '0-w1-s1-v1:1');
    Adresse::enregistrer('voisine', '0-w1-s1-v1:2');
    $locale = Bibliotheque::locale();

    $this->get('/admin/reseau')->assertOk()->assertSee('La Voisine')->assertSee('Éteinte');

    Livewire::test(ManageReseau::class)
        ->assertCanSeeTableRecords([$voisine, $eteinte])
        ->assertCanNotSeeTableRecords([$locale])
        ->assertTableColumnStateSet('adresses_count', 2, $voisine)
        ->filterTable('etat', 'hors_ligne')
        ->assertCanSeeTableRecords([$eteinte])
        ->assertCanNotSeeTableRecords([$voisine]);
});

it('résume le réseau dans un widget : en ligne, hors ligne, clés changées', function () {
    pairDuReseau();
    pairDuReseau(['identifiant' => 'eteinte', 'url' => 'https://eteinte.test', 'etat' => 'hors_ligne']);
    pairDuReseau(['identifiant' => 'changee', 'url' => 'https://changee.test', 'cle_changee_le' => now()]);
    pairDuReseau(['identifiant' => 'sans-url', 'url' => null, 'etat' => 'inconnu']);

    Livewire::test(EtatDuReseau::class)
        ->assertSee('2 / 3')
        ->assertSee('Clés changées');
});

it('sonde un pair : il répond avec la clé attendue', function () {
    $voisine = pairDuReseau(['etat' => 'hors_ligne', 'echecs' => 2]);
    Http::fake(['voisine.test/*' => Http::response(['identifiant' => 'voisine', 'empreinte_cle' => str_repeat('a', 64)])]);

    Livewire::test(ManageReseau::class)
        ->callAction(TestAction::make('sonder')->table($voisine))
        ->assertNotified('La Voisine répond');

    expect($voisine->refresh()->etat)->toBe('en_ligne')->and($voisine->echecs)->toBe(0)->and($voisine->cleAChange())->toBeFalse();
});

it('sonde un pair dont la clé a changé, et le retient', function () {
    $voisine = pairDuReseau();
    Http::fake(['voisine.test/*' => Http::response(['identifiant' => 'voisine', 'empreinte_cle' => str_repeat('b', 64)])]);

    Livewire::test(ManageReseau::class)->callAction(TestAction::make('sonder')->table($voisine));

    expect($voisine->refresh()->cleAChange())->toBeTrue()->and($voisine->empreinte_cle)->toBe(str_repeat('b', 64));
});

it('sonde un pair qui ne répond pas : un échec de plus', function () {
    $voisine = pairDuReseau();
    Http::fake(['voisine.test/*' => Http::response('boum', 500)]);

    Livewire::test(ManageReseau::class)
        ->callAction(TestAction::make('sonder')->table($voisine))
        ->assertNotified('La Voisine ne répond pas');

    expect($voisine->refresh()->echecs)->toBe(1);
});

it('relit l\'annuaire depuis l\'écran Réseau', function () {
    Http::fake(['annuaire.test/*' => Http::response(['pairs' => [
        ['identifiant' => 'nouvelle', 'nom' => 'Nouvelle', 'url' => 'https://nouvelle.test', 'en_ligne' => true, 'empreinte_cle' => str_repeat('c', 64)],
    ]])]);

    Livewire::test(ManageReseau::class)
        ->callAction('relire')
        ->assertNotified('Annuaire relu');

    expect(Bibliotheque::query()->pairs()->where('identifiant', 'nouvelle')->value('etat'))->toBe('en_ligne');
});
