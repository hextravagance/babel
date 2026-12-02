<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Api\V1\Reseau\Pagination;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SignalementController
{
    /** V17 : signale une annotation publique, une collection publique ou un lien court d'ici. Jamais une page. */
    public function store(Request $request): JsonResponse
    {
        $d = Entree::valider($request, [
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', 'in:annotation,collection,lien_court'],
            'cible.id' => ['required', 'string', 'max:64'],
            'motif' => ['required', 'string', 'min:1', 'max:500'],
        ]);
        $type = $d['cible']['type'];
        $id = $d['cible']['id'];

        $existe = match ($type) {
            'annotation' => ctype_digit($id) && Annotation::query()->where('id', $id)->where('est_publique', true)->where('masquee', false)->exists(),
            'collection' => ctype_digit($id) && Collection::query()->visibleDuReseau()->where('id', $id)->exists(),
            'lien_court' => LienCourt::query()->where('slug', $id)->where('masque', false)->exists(),
            default => false, // une page ne se signale jamais ; la validation n'accepte que ces trois types
        };
        if (! $existe) {
            throw ErreurApi::introuvable('id');
        }

        $membre = $request->user('sanctum');

        // Un membre qui signale deux fois le même contenu reçoit son signalement existant (200).
        if ($membre !== null) {
            $existant = Signalement::query()->where('user_id', $membre->id)->where('cible_type', $type)->where('cible_id', $id)->first();
            if ($existant !== null) {
                return response()->json(Presentation::signalement($existant));
            }
        }

        $signalement = Signalement::create([
            'user_id' => $membre?->id,
            'cible_type' => $type,
            'cible_id' => $id,
            'motif' => $d['motif'],
        ])->refresh();

        return response()->json(Presentation::signalement($signalement), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $requete = Signalement::query()->where('user_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (Signalement $s) => Presentation::signalement($s)));
    }
}
