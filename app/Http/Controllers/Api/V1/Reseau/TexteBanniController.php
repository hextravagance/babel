<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Models\TexteBanni;
use Illuminate\Http\JsonResponse;

class TexteBanniController
{
    /**
     * A6, B5 : les textes que nous avons bannis nous-mêmes et qui sont appliqués. Un texte relevé
     * chez un pair n'est jamais republié, et un bannissement levé disparaît de la liste.
     * L'accès est protégé par le middleware `jeton.reseau`.
     */
    public function __invoke(): JsonResponse
    {
        $elements = TexteBanni::query()
            ->publicsPourLeReseau()
            ->orderBy('decide_le')
            ->orderBy('id')
            ->get()
            ->map(fn (TexteBanni $t): array => [
                'texte' => $t->texte,
                'empreinte' => $t->empreinte,
                'motif' => $t->motif,
                'banni_le' => ($t->decide_le ?? $t->created_at)->toIso8601String(),
            ])
            ->all();

        return response()->json(['elements' => $elements]);
    }
}
