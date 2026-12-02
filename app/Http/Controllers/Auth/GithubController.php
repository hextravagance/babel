<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as CompteGithub;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as RedirectionExterne;
use Throwable;

class GithubController extends Controller
{
    /** Aller : on envoie le navigateur chez GitHub (une redirection vers un autre site, d'où le type Symfony). */
    public function redirect(Request $request): RedirectionExterne
    {
        // La connexion part-elle du front (?front=1) ? On s'en souviendra au retour.
        // Sinon on range false, ce qui efface la trace d'une tentative précédente.
        $request->session()->put('depuis_front', $request->boolean('front'));

        return Socialite::driver('github')->redirect();
    }

    /** Retour : GitHub renvoie le navigateur ici, avec un code dans l'URL. */
    public function callback(Request $request): RedirectResponse
    {
        // pull() lit la valeur et la retire de la session
        $front = $request->session()->pull('depuis_front', false);

        try {
            // Vérifie le state, échange le code contre un jeton GitHub, puis lit le profil
            $compte = Socialite::driver('github')->user();
        } catch (Throwable $e) {
            report($e); // le détail part dans storage/logs/laravel.log

            return $this->echec("La connexion avec GitHub n'a pas abouti.", $front);
        }

        if (! $compte->getEmail()) {
            return $this->echec("Votre compte GitHub n'a pas d'adresse email vérifiée.", $front);
        }

        // Même effet qu'un mot de passe correct : la session est ouverte
        Auth::login($this->membre($compte));

        // Parti du front, on revient chez le front : la session le suivra dans son cookie
        return $front
            ? redirect()->away(config('app.frontend_url'))
            : redirect()->intended(route('dashboard'));
    }

    /** Retrouve le membre qui correspond à ce compte GitHub, ou le crée. */
    private function membre(CompteGithub $compte): User
    {
        // 1. Déjà venu par GitHub : on le reconnaît à son identifiant GitHub, qui ne change jamais
        $user = User::firstWhere('github_id', $compte->getId());

        if (! $user) {
            // 2. Un compte créé par mot de passe porte peut-être déjà cette adresse
            $user = User::firstWhere('email', $compte->getEmail());

            // Jamais confirmé : rien ne dit qu'il a été créé par le propriétaire de l'adresse.
            // On ne s'y raccroche pas, on le supprime (il n'a encore rien pu publier).
            if ($user && ! $user->hasVerifiedEmail()) {
                $user->delete();
                $user = null;
            }
        }

        if (! $user) {
            // 3. Toujours personne : c'est un nouveau membre
            $user = new User([
                'name' => $compte->getName() ?? $compte->getNickname(),
                'email' => $compte->getEmail(),
                'password' => Str::password(32), // un mot de passe que personne ne connaît
            ]);
            $user->email_verified_at = now(); // GitHub a déjà vérifié cette adresse
        }

        $user->github_id = $compte->getId();
        $user->avatar = $compte->getAvatar();
        $user->save();

        return $user;
    }

    private function echec(string $message, bool $front = false): RedirectResponse
    {
        return $front
            ? redirect()->away(config('app.frontend_url').'/#/connexion?erreur='.urlencode($message))
            : to_route('login')->withErrors(['github' => $message]);
    }
}
