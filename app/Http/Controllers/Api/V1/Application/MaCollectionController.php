<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Api\V1\Reseau\Pagination;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\Signalement;
use App\Services\Babel\FiltreTextesBannis;
use App\Support\Babel\Adresses;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MaCollectionController
{
    public function __construct(
        private readonly Adresses $adresses,
        private readonly FiltreTextesBannis $filtre,
    ) {}

    /** M4 : publiques et privées, de la plus récemment modifiée à la plus ancienne. */
    public function index(Request $request): JsonResponse
    {
        $requete = $request->user()->collections()->with('pages')
            ->orderByDesc('updated_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (Collection $c) => Presentation::maCollection($c, $this->filtre, avecPages: false)));
    }

    /** M4, M5 : crée une collection vide, privée par défaut. */
    public function store(Request $request): JsonResponse
    {
        $d = Entree::valider($request, [
            'nom' => ['required', 'string', 'min:1', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean'],
        ]);

        $collection = Collection::create([
            'user_id' => $request->user()->id,
            'nom' => $d['nom'],
            'description' => $d['description'] ?? '',
            'publique' => $d['est_publique'] ?? false,
        ]);

        return response()->json($this->vue($collection), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->vue($this->trouver($request, $id, 'view')));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $d = Entree::valider($request, [
            'nom' => ['sometimes', 'required', 'string', 'min:1', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean'],
        ]);
        if ($d === []) {
            throw ErreurApi::parametreInvalide('nom', 'Envoyez au moins un champ à modifier.');
        }

        $collection->fill(array_filter([
            'nom' => $d['nom'] ?? null,
            'publique' => $d['est_publique'] ?? null,
        ], fn ($v) => $v !== null));
        if (array_key_exists('description', $d)) {
            $collection->description = $d['description'] ?? '';
        }
        $collection->save();

        return response()->json($this->vue($collection));
    }

    public function destroy(Request $request, string $id): Response
    {
        $collection = $this->trouver($request, $id, 'delete');

        DB::transaction(function () use ($collection) {
            // Les liens courts partent avec elle (clé étrangère) ; les signalements qui la visent aussi.
            Signalement::query()->where('cible_type', 'collection')->where('cible_id', (string) $collection->id)->delete();
            $collection->delete();
        });

        return response()->noContent();
    }

    /** M4, M13 : range une page ; sans `position`, à la fin ; avec, elle s'insère et décale les suivantes. */
    public function ajouterPage(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $d = Entree::valider($request, [
            'adresse' => ['required', 'string'],
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'position' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        $this->adresses->validerPage($d['adresse']);
        $bibliotheque = $this->adresses->bibliotheque($d['bibliotheque'] ?? null);

        DB::transaction(function () use ($collection, $d, $bibliotheque) {
            $nombre = $collection->pages()->count();
            $position = $d['position'] ?? $nombre + 1;
            if ($position > $nombre + 1) {
                throw ErreurApi::parametreInvalide('position', 'La position doit être comprise entre 1 et '.($nombre + 1).'.');
            }

            // Décale les suivantes de bas en haut pour respecter l'unicité (collection, position).
            CollectionPage::query()->where('collection_id', $collection->id)->where('position', '>=', $position)
                ->orderByDesc('position')->get()->each(fn (CollectionPage $p) => $p->update(['position' => $p->position + 1]));

            CollectionPage::create([
                'collection_id' => $collection->id,
                'position' => $position,
                'bibliotheque' => $bibliotheque,
                'adresse' => $d['adresse'],
            ]);
            $collection->touch();
        });

        return response()->json($this->vue($collection));
    }

    /** M4 : remplace la liste des pages par celle envoyée, renumérotée à partir de 1. */
    public function ordonner(Request $request, string $id): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $d = Entree::valider($request, [
            'pages' => ['required', 'array'],
            'pages.*' => ['array'],
            'pages.*.adresse' => ['required', 'string'],
            'pages.*.bibliotheque' => ['sometimes', 'nullable', 'string'],
        ]);

        $pages = [];
        foreach ($d['pages'] as $page) {
            $this->adresses->validerPage($page['adresse']);
            $pages[] = ['bibliotheque' => $this->adresses->bibliotheque($page['bibliotheque'] ?? null), 'adresse' => $page['adresse']];
        }

        DB::transaction(function () use ($collection, $pages) {
            $anciennes = $collection->pages()->get()->groupBy(fn ($p) => $p->bibliotheque."\0".$p->adresse);
            $collection->pages()->delete();
            foreach ($pages as $i => $page) {
                // La même page peut revenir plusieurs fois : chaque occurrence reprend l'état d'une ancienne
                $ancienne = $anciennes->get($page['bibliotheque']."\0".$page['adresse'])?->shift();
                $aConvertir = $ancienne instanceof CollectionPage && $ancienne->a_convertir;
                CollectionPage::create($page + ['collection_id' => $collection->id, 'position' => $i + 1, 'a_convertir' => $aConvertir]);
            }
            $collection->touch();
        });

        return response()->json($this->vue($collection));
    }

    /** Retire la page à cette position ; les suivantes remontent d'un rang. */
    public function retirerPage(Request $request, string $id, string $position): JsonResponse
    {
        $collection = $this->trouver($request, $id);
        $page = ctype_digit($position) ? $collection->pages()->where('position', (int) $position)->first() : null;
        if ($page === null) {
            throw ErreurApi::introuvable('position');
        }

        DB::transaction(function () use ($collection, $page) {
            $page->delete();
            CollectionPage::query()->where('collection_id', $collection->id)->where('position', '>', $page->position)
                ->orderBy('position')->get()->each(fn (CollectionPage $p) => $p->update(['position' => $p->position - 1]));
            $collection->touch();
        });

        return response()->json($this->vue($collection));
    }

    /** @return array<string, mixed> */
    private function vue(Collection $collection): array
    {
        return Presentation::maCollection($collection->refresh()->load('pages'), $this->filtre);
    }

    /**
     * La ressource du membre connecté, si la Policy l'y autorise. Celle d'un autre membre répond comme
     * une ressource inconnue (404), pour ne rien laisser deviner.
     */
    private function trouver(Request $request, string $id, string $capacite = 'update'): Collection
    {
        $collection = ctype_digit($id) ? Collection::query()->find($id) : null;
        if ($collection === null || $request->user()->cannot($capacite, $collection)) {
            throw ErreurApi::introuvable('id');
        }

        return $collection;
    }
}
