<?php

namespace Database\Seeders;

use App\Models\Critique;
use App\Models\Film;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Votre compte d'administration (mot de passe : password)
        User::factory()->create([
            'name' => 'Admin CinéClub',
            'email' => 'admin@cineclub.test',
        ]);

        $membres = User::factory(5)->create();

        $genres = collect(['Animation', 'Aventure', 'Comédie', 'Documentaire', 'Drame', 'Horreur', 'Science-fiction', 'Thriller'])
            ->map(fn (string $nom) => Genre::create(['nom' => $nom, 'slug' => Str::slug($nom)]));

        Film::factory(30)->create()->each(function (Film $film) use ($genres, $membres) {
            $film->genres()->attach($genres->random(rand(1, 3)));

            Critique::factory(rand(0, 4))->create([
                'film_id' => $film->id,
                'user_id' => fn () => $membres->random()->id,
            ]);
        });
    }
}