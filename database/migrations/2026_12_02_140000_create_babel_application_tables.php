<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables de la porte application (/api/v1/app) : annotations, liens courts, signalements,
 * historique de recherche, annuaire des pairs, et colonnes ajoutées aux tables de la porte réseau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspendu_le')->nullable();
        });

        Schema::table('collection_pages', function (Blueprint $table) {
            $table->boolean('a_convertir')->default(false);
        });

        Schema::table('marque_pages', function (Blueprint $table) {
            $table->string('titre', 100)->nullable();
            $table->boolean('a_convertir')->default(false);
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->string('bibliotheque', 32)->default('');
            $table->smallInteger('valeur')->default(1);
        });

        Schema::create('annotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('bibliotheque', 32);
            $table->text('adresse');
            $table->text('contenu');
            $table->boolean('est_publique')->default(false);
            $table->boolean('masquee')->default(false);
            $table->boolean('a_convertir')->default(false);
            $table->timestamps();
        });

        Schema::create('liens_courts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 12); // adresse | collection
            $table->string('bibliotheque', 32)->nullable();
            $table->text('adresse')->nullable();
            $table->string('niveau', 5)->nullable(); // page | livre
            $table->foreignId('collection_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('passage')->nullable();
            $table->unsignedInteger('visites')->default(0);
            $table->timestamp('expire_le')->nullable();
            $table->boolean('masque')->default(false);
            $table->timestamps();
        });

        Schema::create('signalements', function (Blueprint $table) {
            $table->id();
            // Le signalement survit à la suppression du compte, sans auteur.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cible_type', 12); // annotation | collection | lien_court
            $table->string('cible_id', 64);
            $table->string('motif', 500);
            $table->string('statut', 10)->default('en_attente');
            $table->timestamps();
        });

        Schema::create('recherches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('texte');
            $table->string('mode', 5);
            $table->string('portee', 6); // locale | reseau
            $table->timestamps();
        });

        Schema::create('bibliotheques', function (Blueprint $table) {
            $table->id();
            $table->string('identifiant', 32)->unique();
            $table->string('nom', 100);
            $table->string('description', 1000)->default('');
            $table->string('url')->nullable(); // adresse de base du serveur du pair
            $table->string('application_web')->nullable();
            $table->string('empreinte_cle', 64)->nullable();
            $table->string('etat', 10)->default('inconnu'); // en_ligne | hors_ligne | inconnu
            $table->unsignedInteger('echecs')->default(0);
            $table->timestamp('dernier_contact_le')->nullable();
            $table->timestamp('cle_changee_le')->nullable();
            $table->timestamps();
        });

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
        Schema::dropIfExists('bibliotheques');
        Schema::dropIfExists('recherches');
        Schema::dropIfExists('signalements');
        Schema::dropIfExists('liens_courts');
        Schema::dropIfExists('annotations');

        Schema::table('votes', fn (Blueprint $t) => $t->dropColumn(['bibliotheque', 'valeur']));
        Schema::table('marque_pages', fn (Blueprint $t) => $t->dropColumn(['titre', 'a_convertir']));
        Schema::table('collection_pages', fn (Blueprint $t) => $t->dropColumn('a_convertir'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('suspendu_le'));
    }
};
