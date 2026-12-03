<?php

use App\Events\RechercheReseauTerminee;
use App\Events\ResultatRechercheReseau;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Support\Contrat;

/*
 * V15 en temps réel (Laravel Reverb) : pendant une recherche réseau, chaque résultat de pair part sur
 * le canal public recherche-reseau.{identifiant} (événement « resultat »), puis le bilan (« terminee »).
 */

beforeEach(function () {
    config([
        'babel.cle' => 'base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=',
        'bibliotheque.identifiant' => 'exemple',
    ]);
    app()->forgetInstance(Moteur::class);
});

const RECHERCHE = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';

function pairEnLigne(string $id, string $etat = 'en_ligne'): Bibliotheque
{
    return Bibliotheque::create(['identifiant' => $id, 'nom' => ucfirst($id), 'url' => "http://$id.test", 'etat' => $etat]);
}

function lancerRechercheReseau(): void
{
    test()->postJson('/api/v1/app/recherches-reseau', ['identifiant' => RECHERCHE, 'texte' => 'bonjour', 'mode' => 'exact'])->assertStatus(202);
}

/** @return list<string> les écarts au schéma du contrat */
function ecartsAuContrat(array $donnees, string $schema): array
{
    return Contrat::valider(json_decode((string) json_encode($donnees), false), ['$ref' => "#/components/schemas/$schema"], $schema);
}

it('pousse le résultat de chaque pair, puis le bilan, sur le canal de la recherche', function () {
    Event::fake([ResultatRechercheReseau::class, RechercheReseauTerminee::class]);
    pairEnLigne('voisine');
    pairEnLigne('lointaine');
    pairEnLigne('eteinte', 'hors_ligne');
    Http::fake([
        'voisine.test/*' => Http::response(['bibliotheque' => 'voisine', 'texte_normalise' => 'bonjour', 'mode' => 'exact', 'adresse' => 'babel-w2-s3-v17:204']),
        'lointaine.test/*' => Http::response('trop lent', 500),
    ]);

    lancerRechercheReseau();

    Event::assertDispatchedTimes(ResultatRechercheReseau::class, 2);
    Event::assertDispatched(ResultatRechercheReseau::class, function (ResultatRechercheReseau $e) {
        expect($e->broadcastOn()->name)->toBe('recherche-reseau.'.RECHERCHE)
            ->and($e->broadcastAs())->toBe('resultat')
            ->and(ecartsAuContrat($e->broadcastWith(), 'EvenementResultat'))->toBe([]);

        return $e->resultat['bibliotheque'] === 'voisine' && $e->resultat['statut'] === 'trouve' && $e->resultat['adresse'] === 'babel-w2-s3-v17:204';
    });

    Event::assertDispatchedTimes(RechercheReseauTerminee::class, 1);
    Event::assertDispatched(RechercheReseauTerminee::class, function (RechercheReseauTerminee $e) {
        expect($e->broadcastAs())->toBe('terminee')
            ->and(ecartsAuContrat($e->broadcastWith(), 'EvenementTerminee'))->toBe([]);

        return $e->broadcastWith() === ['identifiant' => RECHERCHE, 'interroges' => 2, 'ont_repondu' => 1, 'absents' => ['eteinte', 'lointaine']];
    });
});

it('envoie le bilan tout de suite quand aucun pair n\'est à interroger', function () {
    Event::fake([ResultatRechercheReseau::class, RechercheReseauTerminee::class]);

    lancerRechercheReseau();

    Event::assertNotDispatched(ResultatRechercheReseau::class);
    Event::assertDispatched(RechercheReseauTerminee::class, fn (RechercheReseauTerminee $e) => $e->interroges === 0 && $e->ontRepondu === 0);
});

it('mène la recherche à son terme même si Reverb est arrêté : l\'état reste lisible', function () {
    // Un diffuseur qui échoue comme Reverb arrêté (BroadcastException), sans attendre un vrai réseau
    Broadcast::extend('en-panne', fn () => new class extends NullBroadcaster
    {
        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException('Reverb ne répond pas');
        }
    });
    config(['broadcasting.default' => 'en-panne', 'broadcasting.connections.en-panne' => ['driver' => 'en-panne']]);
    pairEnLigne('voisine');
    Http::fake(['voisine.test/*' => Http::response(['bibliotheque' => 'voisine', 'texte_normalise' => 'bonjour', 'mode' => 'exact', 'adresse' => 'babel-w2-s3-v17:204'])]);

    lancerRechercheReseau();

    $etat = $this->getJson('/api/v1/app/recherches-reseau/'.RECHERCHE)->assertOk();
    expect($etat->json('etat'))->toBe('terminee')->and($etat->json('resultats.0.statut'))->toBe('trouve');
});

it('publie les paramètres de connexion dans /app/infos quand Reverb est configuré', function () {
    config(['bibliotheque.temps_reel' => ['protocole' => 'pusher', 'cle' => 'cle-publique', 'hote' => 'localhost', 'port' => 8080, 'tls' => false]]);

    $r = $this->getJson('/api/v1/app/infos')->assertOk();

    expect($r->json('temps_reel'))->toBe(['protocole' => 'pusher', 'cle' => 'cle-publique', 'hote' => 'localhost', 'port' => 8080, 'tls' => false]);
    expect(Contrat::ecarts('GET /app/infos', 200, $r->getContent()))->toBe([]);
});
