<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 100);
            $table->string('description', 1000)->default('');
            $table->boolean('publique')->default(false);
            $table->boolean('masquee')->default(false);
            $table->timestamps();
        });

        Schema::create('collection_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('bibliotheque', 32);
            $table->text('adresse');
            $table->unique(['collection_id', 'position']);
        });

        Schema::create('marque_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('bibliotheque', 32);
            $table->text('adresse');
            $table->timestamps();
        });

        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('adresse');
            $table->timestamps();
        });

        Schema::create('textes_bannis', function (Blueprint $table) {
            $table->id();
            $table->text('texte');
            $table->char('empreinte', 64)->unique();
            $table->string('motif', 500)->nullable();
            // local : banni par notre administrateur ; pair : relevé chez une autre bibliothèque
            $table->string('origine', 10)->default('local');
            // propose, applique ou rejete
            $table->string('statut', 10)->default('applique');
            $table->timestamp('banni_le')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('textes_bannis');
        Schema::dropIfExists('votes');
        Schema::dropIfExists('marque_pages');
        Schema::dropIfExists('collection_pages');
        Schema::dropIfExists('collections');
    }
};
