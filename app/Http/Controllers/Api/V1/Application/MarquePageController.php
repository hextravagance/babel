<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Api\V1\Reseau\Pagination;
use App\Models\Adresse;
use App\Models\MarquePage;
use App\Support\Babel\Adresses;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MarquePageController
{
    public function __construct(private readonly Adresses $adresses) {}

    /** M3 : du plus récent au plus ancien, filtrable par bibliothèque ou par livre. */
    public function index(Request $request): JsonResponse
    {
        $requete = $request->user()->marquePages()->orderByDesc('created_at')->orderByDesc('id');

        $bibliotheque = $request->query('bibliotheque');
        if ($bibliotheque !== null && $bibliotheque !== '') {
            if (! is_string($bibliotheque) || preg_match('/^[a-z0-9][a-z0-9-]{1,31}$/', $bibliotheque) !== 1) {
                throw ErreurApi::parametreInvalide('bibliotheque', "L'identifiant de bibliothèque est mal écrit.");
            }
            $requete->whereHas('adresse.bibliotheque', fn ($q) => $q->where('identifiant', $bibliotheque));
        }

        $livre = $request->query('livre');
        if ($livre !== null && $livre !== '') {
            if (! is_string($livre) || str_contains($livre, ':') || preg_match('/^[0-9a-z-]+$/', $livre) !== 1) {
                throw ErreurApi::parametreInvalide('livre', "Le livre doit être une adresse sans ':<page>'.");
            }
            // Tous les marque-pages d'un livre, sans index sur l'hexagone (règle 3)
            $requete->whereHas('adresse', fn ($q) => $q->where('empreinte_livre', Adresse::empreinteDe($livre)));
        }

        return response()->json(Pagination::liste($requete, $request, fn (MarquePage $m) => Presentation::marquePage($m)));
    }

    /** M2, M13 : une page ne se garde qu'une fois par membre. */
    public function store(Request $request): JsonResponse
    {
        $d = Entree::valider($request, [
            'adresse' => ['required', 'string'],
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'titre' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $this->adresses->validerPage($d['adresse']);
        $bibliotheque = $this->adresses->bibliotheque($d['bibliotheque'] ?? null);

        $adresse = Adresse::enregistrer($bibliotheque, $d['adresse']);
        if ($request->user()->marquePages()->where('adresse_id', $adresse->id)->exists()) {
            throw ErreurApi::une(409, 'ERR_ALREADY_EXISTS', 'adresse', 'Cette page est déjà dans vos marque-pages.');
        }

        $marque = MarquePage::create([
            'user_id' => $request->user()->id,
            'adresse_id' => $adresse->id,
            'titre' => $d['titre'] ?? null,
        ])->refresh();

        return response()->json(Presentation::marquePage($marque), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $marque = $this->trouver($request, $id);
        $d = Entree::valider($request, ['titre' => ['present', 'nullable', 'string', 'max:100']]);

        $marque->update(['titre' => $d['titre']]);

        return response()->json(Presentation::marquePage($marque->refresh()));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->trouver($request, $id, 'delete')->delete();

        return response()->noContent();
    }

    /**
     * La ressource du membre connecté, si la Policy l'y autorise. Celle d'un autre membre répond comme
     * une ressource inconnue (404), pour ne rien laisser deviner.
     */
    private function trouver(Request $request, string $id, string $capacite = 'update'): MarquePage
    {
        $marque = ctype_digit($id) ? MarquePage::query()->find($id) : null;
        if ($marque === null || $request->user()->cannot($capacite, $marque)) {
            throw ErreurApi::introuvable('id');
        }

        return $marque;
    }
}
