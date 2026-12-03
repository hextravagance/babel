<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Api\V1\Reseau\Pagination;
use App\Models\Annotation;
use App\Models\Signalement;
use App\Services\Babel\FiltreTextesBannis;
use App\Support\Babel\Adresses;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AnnotationController
{
    public function __construct(
        private readonly Adresses $adresses,
        private readonly FiltreTextesBannis $filtre,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $requete = $request->user()->annotations()->with('user')->orderByDesc('created_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (Annotation $a) => Presentation::annotation($a, $request->user(), $this->filtre)));
    }

    /** M6 : annote une page d'ici ou d'ailleurs, en public ou en privé (2 000 caractères au plus). */
    public function store(Request $request): JsonResponse
    {
        $d = Entree::valider($request, [
            'adresse' => ['required', 'string'],
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'contenu' => ['required', 'string', 'min:1', 'max:2000'],
            'est_publique' => ['required', 'boolean'],
        ]);

        $this->adresses->validerPage($d['adresse']);

        $annotation = Annotation::create([
            'user_id' => $request->user()->id,
            'bibliotheque' => $this->adresses->bibliotheque($d['bibliotheque'] ?? null),
            'adresse' => $d['adresse'],
            'contenu' => $d['contenu'],
            'est_publique' => $d['est_publique'],
        ]);

        return response()->json(Presentation::annotation($annotation->refresh()->load('user'), $request->user(), $this->filtre), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $annotation = $this->trouver($request, $id);
        $d = Entree::valider($request, [
            'contenu' => ['sometimes', 'required', 'string', 'min:1', 'max:2000'],
            'est_publique' => ['sometimes', 'boolean'],
        ]);
        if ($d === []) {
            throw ErreurApi::parametreInvalide('contenu', 'Envoyez au moins un champ à modifier.');
        }

        $annotation->update($d);

        return response()->json(Presentation::annotation($annotation->refresh()->load('user'), $request->user(), $this->filtre));
    }

    public function destroy(Request $request, string $id): Response
    {
        $annotation = $this->trouver($request, $id, 'delete');
        Signalement::query()->where('cible_type', 'annotation')->where('cible_id', (string) $annotation->id)->delete();
        $annotation->delete();

        return response()->noContent();
    }

    /**
     * La ressource du membre connecté, si la Policy l'y autorise. Celle d'un autre membre répond comme
     * une ressource inconnue (404), pour ne rien laisser deviner.
     */
    private function trouver(Request $request, string $id, string $capacite = 'update'): Annotation
    {
        $annotation = ctype_digit($id) ? Annotation::query()->find($id) : null;
        if ($annotation === null || $request->user()->cannot($capacite, $annotation)) {
            throw ErreurApi::introuvable('id');
        }

        return $annotation;
    }
}
