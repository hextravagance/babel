<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFilmRequest;
use App\Http\Requests\UpdateFilmRequest;
use App\Http\Resources\FilmResource;
use App\Models\Film;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;

// 1. Authentification : qui envoie la requête ? Sans jeton valide : 401
#[Middleware('auth:sanctum', except: ['index', 'show'])]
// 2. Autorisation : a-t-il le droit de modifier le catalogue ? Sinon : 403
#[Authorize('gerer-catalogue', except: ['index', 'show'])]
class FilmController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $films = Film::query()
            ->where('publie', true)
            ->with('genres')
            ->withAvg('critiques', 'note')
            ->orderBy('titre')
            ->paginate(12);

        return FilmResource::collection($films);
    }

    public function show(Film $film): FilmResource
    {
        abort_unless($film->publie, 404);

        return new FilmResource($film->load('genres')->loadAvg('critiques', 'note'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreFilmRequest $request): FilmResource
    {
        // safe()->except() : les données validées, sans "genres" qui n'est pas une colonne
        $film = Film::create($request->safe()->except('genres'));
        $film->genres()->sync($request->validated('genres', []));

        // Le modèle vient d'être créé : Laravel répond 201 Created tout seul
        return new FilmResource($film->load('genres'));
    }

    public function update(UpdateFilmRequest $request, Film $film): FilmResource
    {
        $film->update($request->safe()->except('genres'));

        if ($request->has('genres')) {
            $film->genres()->sync($request->validated('genres'));
        }

        return new FilmResource($film->load('genres'));
    }

    public function destroy(Film $film): Response
    {
        $film->delete();

        return response()->noContent(); // 204, pas de corps
    }
}
