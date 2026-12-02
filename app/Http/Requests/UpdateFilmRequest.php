<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFilmRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
{
    return true; // même raison que dans StoreFilmRequest : sans ça, 403 sur chaque PATCH
}

/** @return array<string, array<int, string>> */
public function rules(): array
{
    // "sometimes" : on ne valide un champ que s'il est envoyé (mise à jour partielle)
    return [
        'titre' => ['sometimes', 'required', 'string', 'max:255'],
        'synopsis' => ['sometimes', 'required', 'string'],
        'annee' => ['sometimes', 'required', 'integer', 'min:1888'],
        'duree' => ['sometimes', 'required', 'integer', 'min:1'],
        'publie' => ['sometimes', 'boolean'],
        'genres' => ['sometimes', 'array'],
        'genres.*' => ['integer', 'exists:genres,id'],
    ];
}
}
