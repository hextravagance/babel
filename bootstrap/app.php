<?php

use App\Exceptions\ErreurApi;
use App\Http\Middleware\JetonReseau;
use Babel\Moteur\Erreur\CleInvalide;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // TrimStrings retirerait les espaces en bord de ces champs : il casserait le mode `page`
        // (3 200 caractères exactement), les adresses (qui ne se corrigent pas) et les mots de passe.
        $middleware->trimStrings(except: [
            'texte',
            'passage',
            'mot_de_passe',
            'mot_de_passe_actuel',
            'adresse',
            'adresses',
            'adresses.*',
        ]);

        // Les requêtes d'API venues de notre front reçoivent la session du site (cookie), les autres restent sans état
        $middleware->statefulApi();

        // Derrière ngrok, l'adresse vue par Laravel est celle de l'agent ngrok, qui tourne sur cette machine.
        // On ne fait confiance qu'à lui (boucle locale) : ses en-têtes X-Forwarded-For donnent le vrai
        // appelant, et la limite de débit s'applique par appelant (A10). Jamais '*' : n'importe qui pourrait
        // alors inventer son adresse et repartir avec un quota neuf à chaque requête.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        $middleware->alias([
            'jeton.reseau' => JetonReseau::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport(ErreurApi::class);

        // Sous /api/v1, toute erreur a la forme du contrat : {"erreurs": [{"code", "champ", "message"}]}.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            $erreur = static fn (int $statut, string $code, ?string $champ, string $message, array $entetes = []) => response()->json(
                ['erreurs' => [['code' => $code, 'champ' => $champ, 'message' => $message]]],
                $statut,
                $entetes,
            );

            return match (true) {
                $e instanceof ErreurApi => $e->enReponse(),
                // Réponse déjà prête (par exemple le 429 personnalisé du limiteur de débit).
                $e instanceof HttpResponseException => $e->getResponse(),
                $e instanceof ValidationException => response()->json(['erreurs' => collect($e->errors())->map(
                    fn (array $messages, string $champ): array => [
                        'code' => 'ERR_INVALID_PARAMETER',
                        'champ' => $champ,
                        'message' => $messages[0],
                    ],
                )->values()->all()], 422),
                $e instanceof AuthenticationException => $erreur(401, 'ERR_UNAUTHENTICATED', null, 'Connectez-vous pour continuer.'),
                $e instanceof CleInvalide => $erreur(500, 'ERR_INTERNAL_ERROR', null, "La clé de la bibliothèque est absente ou mal formée : vérifiez l'installation (php artisan babel:verifier)."),
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => $erreur(404, 'ERR_NOT_FOUND', null, "Cette ressource n'existe pas ou n'est pas visible."),
                $e instanceof MethodNotAllowedHttpException => $erreur(405, 'ERR_NOT_FOUND', null, "Cette méthode n'existe pas sur cette route.", ['Allow' => $e->getHeaders()['Allow'] ?? '']),
                $e instanceof HttpExceptionInterface => $erreur($e->getStatusCode(), 'ERR_INTERNAL_ERROR', null, 'La requête a échoué.', $e->getHeaders()),
                default => $erreur(500, 'ERR_INTERNAL_ERROR', null, 'Une erreur interne est survenue.'),
            };
        });
    })->create();
