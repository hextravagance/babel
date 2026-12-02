<?php

namespace Database\Factories;

use App\Models\Film;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Film>
 */
class FilmFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $titre = fake()->unique()->sentence(3, true);

        return [
            'titre' => $titre,
            'slug' => Str::slug($titre),
            'synopsis' => fake()->paragraph(),
            'annee' => fake()->numberBetween(1950, 2026),
            'duree' => fake()->numberBetween(75, 180),
            'affiche' => null,
            'publie' => true,
        ];
    }
}
