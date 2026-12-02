<?php

namespace App\Http\Controllers;

use App\Models\Film;
use Illuminate\View\View;

class FilmController extends Controller
{

    public function show(Film $film): View
    {
        abort_unless($film->publie, 404);

        $film->load('genres');

        return view('films.show', ['film' => $film]);
    }
}