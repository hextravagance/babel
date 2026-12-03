<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Models\User;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use App\Support\Babel\Reglages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class AuthController
{
    /** V19 : crée un compte et ouvre une session. */
    public function inscription(Request $request): JsonResponse
    {
        if (! Reglages::inscriptionsOuvertes()) {
            throw ErreurApi::une(403, 'ERR_REGISTRATION_CLOSED', null, 'Les inscriptions sont fermées.');
        }

        $donnees = Entree::valider($request, [
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        if (User::query()->where('email', $donnees['email'])->exists()) {
            throw ErreurApi::une(409, 'ERR_ALREADY_EXISTS', 'email', 'Un compte utilise déjà cet email.');
        }

        $user = User::create(['name' => $donnees['pseudo'], 'email' => $donnees['email'], 'password' => $donnees['mot_de_passe']]);

        return response()->json($this->session($user), 201);
    }

    /** M1 : ouvre une session. Email inconnu ou mot de passe faux : la même réponse. */
    public function connexion(Request $request): JsonResponse
    {
        $donnees = Entree::valider($request, [
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $donnees['email'])->first();
        if ($user === null || ! Hash::check($donnees['mot_de_passe'], $user->password)) {
            throw ErreurApi::une(401, 'ERR_INVALID_CREDENTIALS', null, 'Email ou mot de passe incorrect.');
        }
        if ($user->suspendu_le !== null) {
            throw ErreurApi::une(403, 'ERR_ACCOUNT_SUSPENDED', null, 'Ce compte est suspendu.');
        }

        return response()->json($this->session($user));
    }

    /** M1 : révoque le jeton utilisé pour cet appel. */
    public function deconnexion(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /** @return array{jeton: string, type: string, utilisateur: array<string, mixed>} */
    private function session(User $user): array
    {
        return [
            'jeton' => $user->createToken('application-web')->plainTextToken,
            'type' => 'Bearer',
            'utilisateur' => Presentation::utilisateur($user),
        ];
    }
}
