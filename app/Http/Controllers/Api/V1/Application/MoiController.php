<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Models\Signalement;
use App\Models\User;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MoiController
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(Presentation::utilisateur($request->user()));
    }

    /** M9 : seuls les champs envoyés changent ; email et mot de passe demandent le mot de passe actuel. */
    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $donnees = Entree::valider($request, [
            'pseudo' => ['sometimes', 'required', 'string', 'min:1', 'max:30'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['sometimes', 'required', 'string', 'min:8', 'max:255'],
            'mot_de_passe_actuel' => ['sometimes', 'required', 'string'],
        ]);

        if (array_intersect_key($donnees, array_flip(['pseudo', 'email', 'mot_de_passe'])) === []) {
            throw ErreurApi::parametreInvalide('pseudo', 'Envoyez au moins un champ à modifier.');
        }

        if (isset($donnees['email']) || isset($donnees['mot_de_passe'])) {
            if (! isset($donnees['mot_de_passe_actuel'])) {
                throw ErreurApi::parametreInvalide('mot_de_passe_actuel', 'Le mot de passe actuel est obligatoire pour changer l\'email ou le mot de passe.');
            }
            if (! Hash::check($donnees['mot_de_passe_actuel'], $user->password)) {
                throw ErreurApi::une(401, 'ERR_INVALID_CREDENTIALS', null, 'Email ou mot de passe incorrect.');
            }
        }

        if (isset($donnees['email']) && $donnees['email'] !== $user->email
            && User::query()->where('email', $donnees['email'])->where('id', '!=', $user->id)->exists()) {
            throw ErreurApi::une(409, 'ERR_ALREADY_EXISTS', 'email', 'Un compte utilise déjà cet email.');
        }

        if (isset($donnees['pseudo'])) {
            $user->name = $donnees['pseudo'];
        }
        if (isset($donnees['email'])) {
            $user->email = $donnees['email'];
        }
        if (isset($donnees['mot_de_passe'])) {
            $user->password = $donnees['mot_de_passe'];
        }
        $user->save();

        return response()->json(Presentation::utilisateur($user->refresh()));
    }

    /** M10 : supprime le compte et ses données ; ses signalements restent, sans auteur. */
    public function destroy(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $donnees = Entree::valider($request, ['mot_de_passe' => ['required', 'string']]);
        if (! Hash::check($donnees['mot_de_passe'], $user->password)) {
            throw ErreurApi::une(401, 'ERR_INVALID_CREDENTIALS', null, 'Email ou mot de passe incorrect.');
        }

        DB::transaction(function () use ($user) {
            // Les signalements visant ce qui disparaît (collections, annotations, liens) partent avec ; les siens restent.
            $user->tokens()->delete();
            foreach (['annotation' => 'annotations', 'collection' => 'collections', 'lien_court' => 'liens_courts'] as $type => $table) {
                $cle = $type === 'lien_court' ? 'slug' : 'id';
                $ids = DB::table($table)->where('user_id', $user->id)->pluck($cle)->map(fn ($v) => (string) $v)->all();
                Signalement::query()->where('cible_type', $type)->whereIn('cible_id', $ids)->delete();
            }
            $user->delete();
        });

        return response()->noContent();
    }
}
