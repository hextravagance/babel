<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();

        Model::preventLazyLoading(!app()->isProduction());

        // Une "capacité" nommée : qui a le droit de modifier le catalogue ?
        Gate::define('gerer-catalogue', fn(User $user): bool => $user->isAdmin());
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * A10 : la porte réseau accepte au moins 60 requêtes par minute et par IP. Au-delà : 429,
     * en-tête Retry-After et la forme d'erreur du contrat (pas celle, par défaut, de Laravel).
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('reseau', fn (Request $request): Limit => Limit::perMinute(config('bibliotheque.quota_par_minute'))
            ->by($request->ip())
            ->response(function (Request $request, array $headers) {
                $attente = max(1, (int) ($headers['Retry-After'] ?? 60));

                return response()->json(['erreurs' => [[
                    'code' => 'ERR_TOO_MANY_REQUESTS',
                    'champ' => null,
                    'message' => "Trop de requêtes, réessayez dans {$attente} secondes.",
                ]]], 429, $headers + ['Retry-After' => (string) $attente]);
            }));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn(): ?Password => app()->isProduction()
                ? Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : null,
        );
    }
}
