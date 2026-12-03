<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Le compte d'administration (mot de passe : password), seul à ouvrir /admin
        User::factory()->admin()->create([
            'name' => 'Administrateur',
            'email' => 'admin@cineclub.test',
        ]);

        User::factory(5)->create();

        // Une collection publique : le testeur de conformité en exige au moins une
        $this->call(BabelSeeder::class);
    }
}
