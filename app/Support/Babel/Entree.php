<?php

namespace App\Support\Babel;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Valide le corps d'une requête : toutes les erreurs sont renvoyées d'un coup, une par champ,
 * en ERR_INVALID_PARAMETER (c'est ce que fait le gestionnaire d'exceptions de /api/v1).
 */
final class Entree
{
    private const MESSAGES = [
        'required' => 'Le champ :attribute est obligatoire.',
        'present' => 'Le champ :attribute est obligatoire.',
        'string' => 'Le champ :attribute doit être une chaîne de caractères.',
        'integer' => 'Le champ :attribute doit être un entier.',
        'boolean' => 'Le champ :attribute doit être vrai ou faux.',
        'array' => 'Le champ :attribute doit être une liste.',
        'email' => "L'email n'est pas valide.",
        'min' => 'Le champ :attribute est trop court ou trop petit.',
        'max' => 'Le champ :attribute est trop long ou trop grand.',
        'in' => "La valeur du champ :attribute n'est pas autorisée.",
        'regex' => 'Le champ :attribute est mal écrit.',
        'date' => 'Le champ :attribute doit être une date ISO 8601.',
        'filled' => 'Le champ :attribute ne peut pas être vide.',
    ];

    /**
     * @param  array<string, mixed>  $regles
     * @return array<string, mixed> les données validées
     */
    public static function valider(Request $request, array $regles): array
    {
        $messages = self::MESSAGES;
        $messages['mot_de_passe.min'] = 'Le mot de passe doit faire au moins 8 caractères.';

        return Validator::make($request->json()->all() ?: $request->all(), $regles, $messages)->validate();
    }
}
