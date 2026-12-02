<?php

namespace App\Http\Middleware;

use App\Exceptions\ErreurApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protège GET /textes-bannis : seul le jeton réseau (dans la configuration, jamais en base)
 * ouvre la route. Absent, mal formé ou faux : la même réponse 401, sans dire lequel.
 * La réponse n'est jamais mise en cache.
 */
class JetonReseau
{
    public function handle(Request $request, Closure $next): Response
    {
        $attendu = config('bibliotheque.jeton_reseau');
        $fourni = $request->bearerToken();

        $valide = is_string($attendu) && $attendu !== ''
            && is_string($fourni) && $fourni !== ''
            && hash_equals($attendu, $fourni);

        if (! $valide) {
            throw ErreurApi::une(
                401,
                'ERR_INVALID_NETWORK_TOKEN',
                null,
                'Cette route est réservée aux bibliothèques du réseau.',
                ['WWW-Authenticate' => 'Bearer', 'Cache-Control' => 'no-store'],
            );
        }

        $reponse = $next($request);
        $reponse->headers->set('Cache-Control', 'no-store');

        return $reponse;
    }
}
