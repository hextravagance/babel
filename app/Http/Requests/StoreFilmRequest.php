<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreFilmRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Le stub généré renvoie false : toute requête serait refusée en 403.
        // Le droit de modifier le catalogue sera vérifié avant, dans le contrôleur
        // (attribut #[Authorize], un peu plus bas dans le tuto). Ici, on laisse passer.
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'titre' => ['required', 'string', 'max:255'],
            'synopsis' => ['required', 'string'],
            'annee' => ['required', 'integer', 'min:1888'],
            'duree' => ['required', 'integer', 'min:1'],
            'publie' => ['boolean'],
            'genres' => ['array'],
            'genres.*' => ['integer', 'exists:genres,id'],
        ];
    }
}