<?php

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;

/*
 * La propriété des ressources du membre passe par des Policies (app/Policies) : seul l'auteur voit,
 * modifie et supprime. Côté API, la ressource d'un autre membre répond 404 (voir ApplicationTest).
 */

it('réserve chaque ressource du membre à son auteur', function () {
    $auteur = User::factory()->create();
    $autre = User::factory()->create();

    $ressources = [
        Collection::create(['user_id' => $auteur->id, 'nom' => 'C', 'description' => '']),
        MarquePage::create(['user_id' => $auteur->id, 'bibliotheque' => 'nico-babel', 'adresse' => '0-w1-s1-v1:1']),
        Annotation::create(['user_id' => $auteur->id, 'bibliotheque' => 'nico-babel', 'adresse' => '0-w1-s1-v1:1', 'contenu' => 'x', 'est_publique' => true]),
        LienCourt::create(['slug' => 'abcd1234', 'user_id' => $auteur->id, 'type' => 'adresse', 'bibliotheque' => 'nico-babel', 'adresse' => '0-w1-s1-v1:1', 'niveau' => 'page']),
        Recherche::create(['user_id' => $auteur->id, 'texte' => 'bonjour', 'mode' => 'exact', 'portee' => 'locale']),
    ];

    foreach ($ressources as $ressource) {
        foreach (['view', 'update', 'delete'] as $capacite) {
            expect($auteur->can($capacite, $ressource))->toBeTrue(class_basename($ressource)." : l'auteur peut $capacite");
            expect($autre->can($capacite, $ressource))->toBeFalse(class_basename($ressource)." : un autre membre ne peut pas $capacite");
        }
    }
});

it('refuse un lien court créé par un visiteur à tout membre', function () {
    $lien = LienCourt::create(['slug' => 'visit123', 'user_id' => null, 'type' => 'adresse', 'bibliotheque' => 'nico-babel', 'adresse' => '0-w1-s1-v1:1', 'niveau' => 'page']);

    expect(User::factory()->create()->can('delete', $lien))->toBeFalse();
});

it('rattache les ressources au membre par ses relations', function () {
    $membre = User::factory()->create();
    $membre->collections()->create(['nom' => 'Mienne', 'description' => '']);
    Collection::create(['user_id' => User::factory()->create()->id, 'nom' => "D'un autre", 'description' => '']);

    expect($membre->collections()->pluck('nom')->all())->toBe(['Mienne']);
});
