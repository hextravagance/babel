<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Identité de la bibliothèque (GET /api/v1/identite)
    |--------------------------------------------------------------------------
    |
    | L'identifiant est remis par la plateforme : il ne change jamais, contrairement
    | à l'URL. Il respecte ^[a-z0-9][a-z0-9-]{1,31}$.
    |
    */

    'identifiant' => env('BABEL_IDENTIFIANT', 'nico-babel'),
    'nom' => env('BABEL_NOM', 'La Bibliothèque de Nicolas'),
    'description' => env('BABEL_DESCRIPTION', ''),
    'application_web' => env('BABEL_APPLICATION_WEB'),

    /*
    |--------------------------------------------------------------------------
    | Jeton réseau
    |--------------------------------------------------------------------------
    |
    | Le même pour toutes les bibliothèques, remis par la plateforme. Il ouvre
    | GET /api/v1/textes-bannis et rien d'autre. Il vit ici, dans .env : jamais
    | en base, jamais dans un journal. Vide, la route reste fermée à tout le monde.
    |
    */

    'jeton_reseau' => env('BABEL_JETON_RESEAU'),

    /*
    |--------------------------------------------------------------------------
    | Contrat d'API et limite de débit
    |--------------------------------------------------------------------------
    |
    | Le contrat impose d'accepter au moins 60 requêtes par minute et par IP
    | sur la porte réseau.
    |
    */

    'contrat' => '1.1.0',

    /*
    |--------------------------------------------------------------------------
    | Annuaire du réseau
    |--------------------------------------------------------------------------
    |
    | Le carnet d'adresses des bibliothèques : la nôtre s'y annonce au démarrage puis toutes les
    | 5 minutes (php artisan babel:annoncer), et y trouve l'adresse des autres. Le secret d'annonce
    | ne sert qu'auprès de l'annuaire, jamais entre bibliothèques : il vit dans .env, jamais dans git.
    | url_publique est l'adresse de ce serveur vue d'internet (ngrok), sans /api/v1 ni barre finale.
    |
    */
    'annuaire' => env('BABEL_ANNUAIRE'),
    'secret_annonce' => env('BABEL_SECRET_ANNONCE'),
    'url_publique' => env('BABEL_URL_PUBLIQUE', env('APP_URL')),

    // Certificats racine pour les appels HTTPS sortants (annuaire, pairs). Utile sous Windows quand PHP n'en a
    // pas (curl.cainfo vide : « cURL error 60 ») : indiquez un fichier .crt ou .pem. Vide : réglage de PHP.
    'ca_bundle' => env('BABEL_CA_BUNDLE'),

    /*
    | Porte application : inscriptions (A8), durée maximale d'un lien court créé sans compte,
    | et paramètres du serveur temps réel (Reverb) ; null = pas de temps réel, l'application web
    | interroge GET /app/recherches-reseau/{identifiant}.
    */
    'inscriptions_ouvertes' => (bool) env('BABEL_INSCRIPTIONS_OUVERTES', true),
    'duree_lien_visiteur_jours' => (int) env('BABEL_DUREE_LIEN_VISITEUR_JOURS', 30),
    // Publié seulement si les événements partent vraiment vers Reverb (BROADCAST_CONNECTION=reverb).
    'temps_reel' => env('BROADCAST_CONNECTION') === 'reverb' && env('REVERB_APP_KEY') ? [
        'protocole' => 'pusher',
        'cle' => env('REVERB_APP_KEY'),
        'hote' => env('REVERB_HOST', 'localhost'),
        'port' => (int) env('REVERB_PORT', 8080),
        'tls' => env('REVERB_SCHEME', 'http') === 'https',
    ] : null,
    'quota_par_minute' => (int) env('BABEL_QUOTA_PAR_MINUTE', 120),

];
