<?php

namespace Database\Seeders;

use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * De quoi passer le testeur de conformité : GET /collections/{id} exige au moins une collection
 * publique. Sans effet si elle existe déjà (php artisan db:seed --class=BabelSeeder).
 */
class BabelSeeder extends Seeder
{
    public function run(): void
    {
        $membre = User::firstOrCreate(
            ['email' => 'bibliothecaire@example.test'],
            ['name' => 'Bibliothécaire', 'password' => Str::password(32), 'email_verified_at' => now()],
        );

        $collection = Collection::firstOrCreate(
            ['user_id' => $membre->id, 'nom' => 'Les premières pages'],
            ['description' => 'Le tout début de la bibliothèque.', 'publique' => true, 'masquee' => false],
        );

        if ($collection->pages()->doesntExist()) {
            foreach (['0-w1-s1-v1:1', '0-w1-s1-v1:2', '0-w1-s1-v1:3'] as $i => $adresse) {
                CollectionPage::create([
                    'collection_id' => $collection->id,
                    'position' => $i + 1,
                    'bibliotheque' => (string) config('bibliotheque.identifiant'),
                    'adresse' => $adresse,
                ]);
            }
        }
    }
}
