<?php

namespace App\Services\Babel;

use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envoie un événement au serveur temps réel (Reverb) sans jamais faire échouer ce qui l'envoie :
 * si Reverb est arrêté, l'application web retrouve le même état sur GET /app/recherches-reseau/{id}.
 */
final class Diffusion
{
    public static function envoyer(ShouldBroadcast $evenement): void
    {
        try {
            broadcast($evenement);
        } catch (Throwable $e) {
            Log::warning('Temps réel indisponible : '.$e->getMessage(), ['evenement' => $evenement::class]);
        }
    }
}
