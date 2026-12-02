<?php

use App\Http\Controllers\Auth\GithubController;
use App\Http\Controllers\FilmController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('films', 'pages::films.index')->name('films.index');
    Route::get('films/{film}', [FilmController::class, 'show'])->name('films.show');
});

require __DIR__.'/settings.php';

// Connexion avec GitHub : l'aller, puis le retour.
// En dehors du groupe auth : ces deux routes servent justement à se connecter.
Route::get('/auth/github/redirect', [GithubController::class, 'redirect'])->name('github.redirect');
Route::get('/auth/github/callback', [GithubController::class, 'callback'])->name('github.callback');
