<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Le projet est parti du tuto CinéClub : ses tables (films, genres, critiques) ne servent pas à Babel.
 * Les migrations qui les créaient ont été retirées ; celle-ci les supprime d'une base déjà migrée.
 * Sur une installation neuve, elle ne fait rien.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('critiques');
        Schema::dropIfExists('film_genre');
        Schema::dropIfExists('films');
        Schema::dropIfExists('genres');
    }

    public function down(): void
    {
        // Rien à recréer : ces tables n'appartiennent plus au projet.
    }
};
