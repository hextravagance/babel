<?php

use App\Filament\Resources\Comptes\Pages\ManageComptes;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\MarquePage;
use App\Models\Signalement;
use App\Models\User;
use App\Services\Babel\Moderation;
use Babel\Moteur\Moteur;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

/*
 * A2 (supprimer un compte) et A3 (promouvoir un membre administrateur, pour partager la modération).
 */

beforeEach(function () {
    config([
        'babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=',
        'bibliotheque.identifiant' => 'exemple',
    ]);
    app()->forgetInstance(Moteur::class);

    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
    Filament::setCurrentPanel('admin');
});

it('promeut un membre administrateur : il entre au back-office', function () {
    $membre = User::factory()->create();
    $this->actingAs($membre)->get('/admin')->assertForbidden();

    $this->actingAs($this->admin);
    Livewire::test(ManageComptes::class)
        ->assertActionHidden(TestAction::make('retrograder')->table($membre))
        ->callAction(TestAction::make('promouvoir')->table($membre))
        ->assertNotified('Membre promu administrateur');

    expect($membre->refresh()->isAdmin())->toBeTrue();
    $this->actingAs($membre)->get('/admin/signalements')->assertOk();
});

it('ne promeut pas un compte suspendu', function () {
    $suspendu = User::factory()->create(['suspendu_le' => now()]);

    Livewire::test(ManageComptes::class)->assertActionHidden(TestAction::make('promouvoir')->table($suspendu));
    expect(fn () => app(Moderation::class)->promouvoir($suspendu))->toThrow(RuntimeException::class);
    expect($suspendu->refresh()->isAdmin())->toBeFalse();
});

it('rétrograde un autre administrateur, jamais soi-même ni le dernier', function () {
    $autre = User::factory()->admin()->create();

    Livewire::test(ManageComptes::class)
        ->assertActionHidden(TestAction::make('retrograder')->table($this->admin))
        ->callAction(TestAction::make('retrograder')->table($autre))
        ->assertNotified('Droits d\'administration retirés');
    expect($autre->refresh()->isAdmin())->toBeFalse();

    // Le seul administrateur restant ne peut pas être rétrogradé, même par un appel direct
    $moderation = app(Moderation::class);
    expect(fn () => $moderation->retrograder($this->admin, $this->admin))->toThrow(RuntimeException::class, 'propres droits');
    expect(fn () => $moderation->retrograder($this->admin, $autre))->toThrow(RuntimeException::class, 'dernier administrateur');
    expect($this->admin->refresh()->isAdmin())->toBeTrue();
});

it('supprime un compte et ses données ; ses signalements restent, sans auteur', function () {
    $membre = User::factory()->create();
    $autre = User::factory()->create();
    $membre->createToken('app');
    $adresse = Adresse::enregistrer('exemple', '0-w1-s1-v1:1');
    MarquePage::create(['user_id' => $membre->id, 'adresse_id' => $adresse->id]);
    Collection::create(['user_id' => $membre->id, 'nom' => 'À moi', 'publique' => true]);
    $annotationDAutrui = Annotation::create(['user_id' => $autre->id, 'adresse_id' => $adresse->id, 'contenu' => 'x', 'est_publique' => true]);
    $signalement = Signalement::create(['annotation_id' => $annotationDAutrui->id, 'user_id' => $membre->id, 'motif' => 'spam', 'statut' => 'en_attente']);

    Livewire::test(ManageComptes::class)
        ->callAction(TestAction::make('supprimer')->table($membre))
        ->assertNotified('Compte supprimé');

    expect(User::find($membre->id))->toBeNull()
        ->and(MarquePage::query()->where('user_id', $membre->id)->count())->toBe(0)
        ->and(Collection::query()->where('user_id', $membre->id)->count())->toBe(0)
        ->and($signalement->refresh()->user_id)->toBeNull();
});

it('ne supprime pas un administrateur : on le rétrograde d\'abord', function () {
    $autre = User::factory()->admin()->create();

    Livewire::test(ManageComptes::class)
        ->assertActionHidden(TestAction::make('supprimer')->table($autre))
        ->assertActionHidden(TestAction::make('supprimer')->table($this->admin));

    expect(fn () => app(Moderation::class)->supprimer($autre, $this->admin))->toThrow(RuntimeException::class);
    expect(User::find($autre->id))->not->toBeNull();
});

it('filtre les comptes par rôle', function () {
    $membre = User::factory()->create();

    Livewire::test(ManageComptes::class)
        ->filterTable('role', 'admin')
        ->assertCanSeeTableRecords([$this->admin])
        ->assertCanNotSeeTableRecords([$membre]);
});
