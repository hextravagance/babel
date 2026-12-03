<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les réglages de la bibliothèque que l'administrateur change depuis le back-office (A8) : nom,
 * description, inscriptions, durée des liens courts des visiteurs. Sans ligne, c'est .env qui décide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglages', function (Blueprint $table) {
            $table->id();
            $table->string('cle', 64)->unique();
            $table->text('valeur')->nullable(); // JSON ; null pour « aucun » (pas d'application web, par exemple)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reglages');
    }
};
