<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TokenController extends Controller
{
    /** @return array{token: string} */
    public function __invoke(Request $request): array
    {
        $identifiants = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', $identifiants['email'])->first();

        if (! $user || ! Hash::check($identifiants['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Ces identifiants ne correspondent à aucun compte.',
            ]);
        }

        // Inscription ouverte : on n'arme pas un compte dont l'email n'a jamais été confirmé
        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => "Confirmez d'abord votre adresse email.",
            ]);
        }

        return [
            'token' => $user->createToken($identifiants['device_name'])->plainTextToken,
        ];
    }
}