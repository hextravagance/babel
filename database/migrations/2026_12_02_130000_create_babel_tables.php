<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le cœur du MLD (livrable 3) : les bibliothèques du réseau, la nôtre comprise (règle 5), les textes
 * bannis (règles 16, 17) et les adresses (règles 1 à 4). Aucune page en base : une adresse suffit à
 * retrouver son texte. Toutes les tables qui désignent une page pointent vers `adresses`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bibliotheques', function (Blueprint $table) {
            $table->id();
            // Identifiant stable donné par l'annuaire ; l'URL, elle, change (règle 6)
            $table->string('identifiant', 40)->unique();
            $table->string('nom', 100);
            $table->string('description', 1000)->default('');
            $table->string('url')->nullable(); // adresse de base du serveur du pair, nulle pour la nôtre
            $table->string('application_web')->nullable();
            // Une seule ligne vraie : la nôtre (règle 5)
            $table->boolean('est_locale')->default(false);
            $table->string('etat', 10)->default('inconnu'); // en_ligne | hors_ligne | inconnu
            $table->unsignedInteger('echecs')->default(0); // échecs consécutifs
            $table->timestamp('dernier_contact_le')->nullable();
            $table->char('empreinte_cle', 64)->nullable();
            $table->timestamp('cle_changee_le')->nullable();
            $table->timestamps();
        });

        Schema::create('textes_bannis', function (Blueprint $table) {
            $table->id();
            $table->text('texte'); // en clair, normalisé : il faut le texte pour le chercher (règle 16)
            $table->char('empreinte', 64)->unique(); // SHA-256 du texte, contre les doublons
            $table->string('motif', 500)->nullable();
            // La bibliothèque qui l'a banni en premier : la nôtre, ou le pair chez qui on l'a relevé
            $table->foreignId('origine_id')->constrained('bibliotheques');
            $table->string('statut', 10)->default('applique'); // propose | applique | rejete (règle 17)
            $table->timestamp('decide_le')->nullable();
            $table->timestamps();
        });

        Schema::create('adresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bibliotheque_id')->constrained('bibliotheques');
            // Les coordonnées en colonnes séparées (règle 3)
            $table->text('hexagone'); // base 36, jusqu'à 3 004 caractères
            $table->unsignedTinyInteger('mur');
            $table->unsignedTinyInteger('etagere');
            $table->unsignedTinyInteger('volume');
            $table->unsignedSmallInteger('page')->nullable(); // nulle : un livre entier (règle 4)
            // SHA-256 de l'adresse écrite : un hexagone est trop long pour un index unique (règle 2)
            $table->char('empreinte', 64);
            $table->char('empreinte_livre', 64);
            // La page contient un texte banni appliqué : le premier trouvé suffit (règle 18)
            $table->foreignId('texte_banni_id')->nullable()->constrained('textes_bannis')->nullOnDelete();
            // Dernière vérification contre les textes bannis ; nulle : à vérifier par la tâche de fond
            $table->timestamp('verifiee_le')->nullable();
            $table->timestamps();

            $table->unique(['bibliotheque_id', 'empreinte']);
            $table->index(['bibliotheque_id', 'empreinte_livre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adresses');
        Schema::dropIfExists('textes_bannis');
        Schema::dropIfExists('bibliotheques');
    }
};
