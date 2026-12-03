<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ce que les membres enregistrent (règles 7 à 12), la modération (règles 13 à 15) et les statistiques
 * (règle 21). Une page est toujours désignée par `adresse_id`, jamais recopiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 10)->default('membre'); // membre | admin
            $table->timestamp('suspendu_le')->nullable();
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 100);
            $table->string('description', 1000)->default('');
            $table->boolean('publique')->default(false);
            $table->timestamp('masque_le')->nullable(); // masquer, c'est dater (règle 14)
            $table->timestamps();
        });

        // Une collection est ordonnée, et une même page peut y revenir (règle 8)
        Schema::create('collection_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->boolean('a_convertir')->default(false); // importée, pas encore retrouvée ici (M12)
            $table->unique(['collection_id', 'position']);
        });

        // Un marque-page est privé, une fois par page et par membre (règle 7)
        Schema::create('marque_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->string('titre', 100)->nullable();
            $table->boolean('a_convertir')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'adresse_id']);
        });

        // Un vote par membre et par page, +1 ou -1 (règle 10)
        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->smallInteger('valeur');
            $table->timestamps();
            $table->unique(['user_id', 'adresse_id']);
        });

        // Une annotation de 2 000 caractères au plus, publique ou privée (règle 9)
        Schema::create('annotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->text('contenu');
            $table->boolean('est_publique')->default(false);
            $table->timestamp('masque_le')->nullable();
            $table->boolean('a_convertir')->default(false);
            $table->timestamps();
        });

        // Exactement une cible : une adresse (page ou livre) ou une collection (règle 11)
        Schema::create('liens_courts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // nul : un visiteur
            $table->foreignId('adresse_id')->nullable()->constrained('adresses');
            $table->foreignId('collection_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('passage')->nullable(); // le texte à surligner, jamais sa position
            $table->unsignedInteger('visites')->default(0);
            $table->timestamp('expire_le')->nullable(); // obligatoire sans compte
            $table->timestamp('masque_le')->nullable();
            $table->timestamps();
        });

        // Un signalement vise un seul contenu publié, par une vraie clé étrangère (règle 13).
        // Si le contenu disparaît, ses signalements partent avec ; si l'auteur part, ils restent sans auteur.
        Schema::create('signalements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annotation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('lien_court_id')->nullable()->constrained('liens_courts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // l'auteur ; nul : un visiteur
            $table->string('motif', 500);
            $table->string('statut', 10)->default('en_attente'); // en_attente | traite | rejete
            $table->foreignId('traite_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traite_le')->nullable();
            $table->timestamps();
        });

        // Seules les recherches des membres sont gardées, sans l'adresse trouvée (règle 12)
        Schema::create('recherches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('texte');
            $table->string('mode', 5);
            $table->string('portee', 6); // locale | reseau
            $table->timestamps();
        });

        // Des compteurs par jour, pas une ligne par page lue (règle 21)
        Schema::create('activite_jour', function (Blueprint $table) {
            $table->date('jour')->primary();
            $table->unsignedBigInteger('pages_lues')->default(0);
            $table->unsignedBigInteger('recherches')->default(0);
        });

        // Le suivi de la conversion d'un import (M12) : pas une donnée du MLD, l'état d'une tâche de fond
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('derniere_tentative_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imports');
        Schema::dropIfExists('activite_jour');
        Schema::dropIfExists('recherches');
        Schema::dropIfExists('signalements');
        Schema::dropIfExists('liens_courts');
        Schema::dropIfExists('annotations');
        Schema::dropIfExists('votes');
        Schema::dropIfExists('marque_pages');
        Schema::dropIfExists('collection_pages');
        Schema::dropIfExists('collections');

        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'suspendu_le']));
    }
};
