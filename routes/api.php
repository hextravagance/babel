<?php

use App\Http\Controllers\Api\FilmController;
use App\Http\Controllers\Api\TokenController;
use App\Http\Controllers\Api\V1\Application\AnnotationController;
use App\Http\Controllers\Api\V1\Application\AuthController;
use App\Http\Controllers\Api\V1\Application\BibliothequeDistanteController;
use App\Http\Controllers\Api\V1\Application\DonneesController;
use App\Http\Controllers\Api\V1\Application\HistoriqueController;
use App\Http\Controllers\Api\V1\Application\InfosController;
use App\Http\Controllers\Api\V1\Application\LectureController;
use App\Http\Controllers\Api\V1\Application\LienCourtController;
use App\Http\Controllers\Api\V1\Application\MaCollectionController;
use App\Http\Controllers\Api\V1\Application\MarquePageController;
use App\Http\Controllers\Api\V1\Application\MoiController;
use App\Http\Controllers\Api\V1\Application\RechercheController as ApplicationRechercheController;
use App\Http\Controllers\Api\V1\Application\SignalementController;
use App\Http\Controllers\Api\V1\Reseau\CollectionController;
use App\Http\Controllers\Api\V1\Reseau\IdentiteController;
use App\Http\Controllers\Api\V1\Reseau\PageController as ReseauPageController;
use App\Http\Controllers\Api\V1\Reseau\PagePopulaireController;
use App\Http\Controllers\Api\V1\Reseau\RechercheController;
use App\Http\Controllers\Api\V1\Reseau\TexteBanniController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:sanctum')->name('user');

    // 6 tentatives par minute au maximum : on freine les essais de mots de passe
    Route::post('/tokens', TokenController::class)->middleware('throttle:6,1')->name('tokens.store');

    Route::apiResource('films', FilmController::class);
});

/*
|--------------------------------------------------------------------------
| Contrat d'API Babel : la porte réseau, /api/v1
|--------------------------------------------------------------------------
|
| Ce que les autres bibliothèques, la plateforme et le testeur de conformité appellent.
| Ouverte en lecture, sauf /textes-bannis (jeton réseau). Pas de ->where() sur {adresse} :
| une adresse refusée doit recevoir une erreur du contrat, pas la page 404 de Laravel.
|
*/
Route::prefix('v1')->name('api.v1.')->middleware('throttle:reseau')->group(function () {
    Route::get('/identite', IdentiteController::class)->name('identite');

    Route::get('/pages/{adresse}', [ReseauPageController::class, 'show'])->name('pages.show');
    Route::post('/lectures', [ReseauPageController::class, 'lectures'])->name('lectures');
    Route::post('/recherches', RechercheController::class)->name('recherches');

    Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
    Route::get('/collections/{id}', [CollectionController::class, 'show'])->name('collections.show');
    Route::get('/pages-populaires', PagePopulaireController::class)->name('pages-populaires');

    Route::get('/textes-bannis', TexteBanniController::class)->middleware('jeton.reseau')->name('textes-bannis');
});

/*
|--------------------------------------------------------------------------
| Contrat d'API Babel : la porte application, /api/v1/app
|--------------------------------------------------------------------------
|
| Ce que l'application web Angular appelle. Le visiteur n'a pas de jeton ; le membre envoie
| `Authorization: Bearer …` (jeton Sanctum obtenu à la connexion). Une route « membre » répond
| 401 sans jeton valide. `/app/hasard` est déclaré avant les routes `{adresse}`.
|
*/
Route::prefix('v1/app')->name('api.v1.app.')->middleware('throttle:reseau')->group(function () {
    // Visiteur ou membre
    Route::get('/infos', [InfosController::class, 'infos'])->name('infos');
    Route::get('/bibliotheques', [InfosController::class, 'bibliotheques'])->name('bibliotheques');
    Route::get('/bibliotheques/{identifiant}/collections', [BibliothequeDistanteController::class, 'collections'])->name('bibliotheques.collections');
    Route::get('/bibliotheques/{identifiant}/collections/{id}', [BibliothequeDistanteController::class, 'collection'])->name('bibliotheques.collection');
    Route::get('/bibliotheques/{identifiant}/pages-populaires', [BibliothequeDistanteController::class, 'pagesPopulaires'])->name('bibliotheques.populaires');

    Route::post('/auth/inscription', [AuthController::class, 'inscription'])->name('auth.inscription');
    Route::post('/auth/connexion', [AuthController::class, 'connexion'])->name('auth.connexion');

    Route::get('/hasard', [LectureController::class, 'hasard'])->name('hasard');
    Route::get('/pages/{adresse}', [LectureController::class, 'page'])->name('pages.show');

    Route::post('/recherches', [ApplicationRechercheController::class, 'locale'])->name('recherches');
    Route::post('/recherches-reseau', [ApplicationRechercheController::class, 'lancerReseau'])->name('recherches-reseau.lancer');
    Route::get('/recherches-reseau/{identifiant}', [ApplicationRechercheController::class, 'etatReseau'])->name('recherches-reseau.etat');

    Route::post('/liens-courts', [LienCourtController::class, 'store'])->name('liens-courts.store');
    Route::get('/liens-courts/{slug}', [LienCourtController::class, 'show'])->name('liens-courts.show');
    Route::post('/signalements', [SignalementController::class, 'store'])->name('signalements.store');

    // Membre
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/deconnexion', [AuthController::class, 'deconnexion'])->name('auth.deconnexion');

        Route::get('/moi', [MoiController::class, 'show'])->name('moi.show');
        Route::patch('/moi', [MoiController::class, 'update'])->name('moi.update');
        Route::delete('/moi', [MoiController::class, 'destroy'])->name('moi.destroy');

        Route::put('/pages/{adresse}/vote', [LectureController::class, 'voter'])->name('pages.vote');
        Route::delete('/pages/{adresse}/vote', [LectureController::class, 'retirerVote'])->name('pages.vote.retirer');

        Route::get('/moi/liens-courts', [LienCourtController::class, 'index'])->name('moi.liens-courts');
        Route::delete('/moi/liens-courts/{slug}', [LienCourtController::class, 'destroy'])->name('moi.liens-courts.destroy');

        Route::get('/moi/marque-pages', [MarquePageController::class, 'index'])->name('moi.marque-pages');
        Route::post('/moi/marque-pages', [MarquePageController::class, 'store'])->name('moi.marque-pages.store');
        Route::patch('/moi/marque-pages/{id}', [MarquePageController::class, 'update'])->name('moi.marque-pages.update');
        Route::delete('/moi/marque-pages/{id}', [MarquePageController::class, 'destroy'])->name('moi.marque-pages.destroy');

        Route::get('/moi/collections', [MaCollectionController::class, 'index'])->name('moi.collections');
        Route::post('/moi/collections', [MaCollectionController::class, 'store'])->name('moi.collections.store');
        Route::get('/moi/collections/{id}', [MaCollectionController::class, 'show'])->name('moi.collections.show');
        Route::patch('/moi/collections/{id}', [MaCollectionController::class, 'update'])->name('moi.collections.update');
        Route::delete('/moi/collections/{id}', [MaCollectionController::class, 'destroy'])->name('moi.collections.destroy');
        Route::post('/moi/collections/{id}/pages', [MaCollectionController::class, 'ajouterPage'])->name('moi.collections.pages.ajouter');
        Route::put('/moi/collections/{id}/pages', [MaCollectionController::class, 'ordonner'])->name('moi.collections.pages.ordonner');
        Route::delete('/moi/collections/{id}/pages/{position}', [MaCollectionController::class, 'retirerPage'])->name('moi.collections.pages.retirer');

        Route::get('/moi/annotations', [AnnotationController::class, 'index'])->name('moi.annotations');
        Route::post('/moi/annotations', [AnnotationController::class, 'store'])->name('moi.annotations.store');
        Route::patch('/moi/annotations/{id}', [AnnotationController::class, 'update'])->name('moi.annotations.update');
        Route::delete('/moi/annotations/{id}', [AnnotationController::class, 'destroy'])->name('moi.annotations.destroy');

        Route::get('/moi/signalements', [SignalementController::class, 'index'])->name('moi.signalements');

        Route::get('/moi/recherches', [HistoriqueController::class, 'recherches'])->name('moi.recherches');
        Route::delete('/moi/recherches', [HistoriqueController::class, 'viderRecherches'])->name('moi.recherches.vider');
        Route::delete('/moi/recherches/{id}', [HistoriqueController::class, 'supprimerRecherche'])->name('moi.recherches.destroy');
        Route::get('/moi/votes', [HistoriqueController::class, 'votes'])->name('moi.votes');

        Route::get('/moi/export', [DonneesController::class, 'exporter'])->name('moi.export');
        Route::post('/moi/import', [DonneesController::class, 'importer'])->name('moi.import');
        Route::get('/moi/import', [DonneesController::class, 'etatImport'])->name('moi.import.etat');
    });
});