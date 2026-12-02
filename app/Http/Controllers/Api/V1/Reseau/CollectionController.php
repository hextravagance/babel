<?php

namespace App\Http\Controllers\Api\V1\Reseau;

use App\Exceptions\ErreurApi;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Services\Babel\FiltreTextesBannis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectionController
{
    public function __construct(private readonly FiltreTextesBannis $filtre) {}

    /** B3 : les collections publiques et non masquées, de la plus récemment modifiée à la plus ancienne. */
    public function index(Request $request): JsonResponse
    {
        ['lot' => $lot, 'taille' => $taille] = Pagination::lire($request);

        $requete = Collection::query()->visibleDuReseau();
        $total = (clone $requete)->count();

        $collections = $requete
            ->with('pages')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->forPage($lot, $taille)
            ->get();

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => $total,
            'elements' => $collections->map(fn (Collection $c): array => $this->resume($c, $this->pagesMontrees($c)))->all(),
        ]);
    }

    /** B3 : une collection publique, avec ses pages dans l'ordre. Privée, masquée ou inconnue : même 404. */
    public function show(string $id): JsonResponse
    {
        $collection = ctype_digit($id)
            ? Collection::query()->visibleDuReseau()->with('pages')->find($id)
            : null;

        if ($collection === null) {
            throw ErreurApi::introuvable('id');
        }

        $pages = $this->pagesMontrees($collection);

        return response()->json($this->resume($collection, $pages) + [
            'pages' => array_map(fn ($p): array => [
                'position' => (int) $p->position,
                'bibliotheque' => $p->bibliotheque,
                'adresse' => $p->adresse,
            ], $pages),
        ]);
    }

    /**
     * Les pages non marquées par un texte banni, avec leur position d'origine.
     *
     * @return list<CollectionPage>
     */
    private function pagesMontrees(Collection $collection): array
    {
        return array_values($collection->pages
            ->reject(fn (CollectionPage $p): bool => $this->filtre->estMarquee($p->bibliotheque, $p->adresse))
            ->all());
    }

    /**
     * @param  list<CollectionPage>  $pages
     * @return array<string, mixed>
     */
    private function resume(Collection $c, array $pages): array
    {
        return [
            'id' => (string) $c->id,
            'nom' => $c->nom,
            'description' => (string) $c->description,
            'nombre_pages' => count($pages),
            'maj_le' => $c->updated_at->toIso8601String(),
        ];
    }
}
