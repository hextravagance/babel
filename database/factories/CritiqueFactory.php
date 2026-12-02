<?php

namespace Database\Factories;

use App\Models\Critique;
use App\Models\Film;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Critique>
 */
class CritiqueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'film_id' => Film::factory(),
            'user_id' => User::factory(),
            'note' => fake()->numberBetween(1, 5),
            'commentaire' => fake()->paragraph(),
        ];
    }
}
