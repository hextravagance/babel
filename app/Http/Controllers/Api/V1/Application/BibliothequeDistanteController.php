<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Api\V1\Reseau\CollectionController;
use App\Http\Controllers\Api\V1\Reseau\PagePopulaireController;
use App\Http\Controllers\Api\V1\Reseau\Pagination;
use App\Models\Bibliotheque;
use App\Services\Babel\FiltreTextesBannis;
use App\Services\Babel\PairClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * V13, V21 : les collections et pages populaires d'une bibliothèque du réseau. Pour la nôtre, ce
 * sont celles de la porte réseau ; pour un pair, notre serveur les relève chez lui, vérifie la
 * réponse contre le contrat et retire ce qui contient un de nos textes bannis. Rien n'est enregistré.
 */
class BibliothequeDistanteController
{
    public function __construct(
        private readonly PairClient $pairs,
        private readonly FiltreTextesBannis $filtre,
    ) {}

    public function collections(Request $request, string $identifiant): JsonResponse
    {
        if ($this->estLocale($identifiant)) {
            return app(CollectionController::class)->index($request);
        }

        $pair = $this->pair($identifiant);
        ['lot' => $lot, 'taille' => $taille] = Pagination::lire($request);
        $reponse = $this->pairs->get($pair, '/collections', ['lot' => $lot, 'taille' => $taille]);

        if (! is_array($reponse['elements'] ?? null) || ! isset($reponse['total'])) {
            $this->pairs->echec($pair);
        }

        return response()->json([
            'lot' => $lot,
            'taille' => $taille,
            'total' => (int) $reponse['total'],
            'elements' => array_map(fn (array $c): array => [
                'id' => (string) ($c['id'] ?? ''),
                'nom' => (string) ($c['nom'] ?? ''),
                'description' => (string) ($c['description'] ?? ''),
                'nombre_pages' => (int) ($c['nombre_pages'] ?? 0),
                'maj_le' => $c['maj_le'] ?? null,
            ], array_slice(array_values(array_filter($reponse['elements'], 'is_array')), 0, $taille)),
        ]);
    }

    public function collection(string $identifiant, string $id): JsonResponse
    {
        if ($this->estLocale($identifiant)) {
            return app(CollectionController::class)->show($id);
        }

        $pair = $this->pair($identifiant);
        $c = $this->pairs->get($pair, '/collections/'.rawurlencode($id));
        if (! is_array($c['pages'] ?? null) || ! isset($c['id'], $c['nom'])) {
            $this->pairs->echec($pair);
        }

        $pages = array_map(fn (array $p): array => [
            'position' => (int) ($p['position'] ?? 0),
            'bibliotheque' => (string) ($p['bibliotheque'] ?? $identifiant),
            'adresse' => (string) ($p['adresse'] ?? ''),
        ], array_values(array_filter($c['pages'], 'is_array')));

        // On lit les pages (POST /lectures chez chaque bibliothèque désignée) et on retire celles
        // qui contiennent un de nos textes bannis appliqués.
        $pages = $this->filtre->filtrerPages($pages);

        return response()->json([
            'id' => (string) $c['id'],
            'nom' => (string) $c['nom'],
            'description' => (string) ($c['description'] ?? ''),
            'nombre_pages' => count($pages),
            'maj_le' => $c['maj_le'] ?? null,
            'pages' => $pages,
        ]);
    }

    public function pagesPopulaires(Request $request, string $identifiant): JsonResponse
    {
        if ($this->estLocale($identifiant)) {
            return app(PagePopulaireController::class)($request);
        }

        $pair = $this->pair($identifiant);
        ['taille' => $taille] = Pagination::lire($request, avecLot: false);
        $reponse = $this->pairs->get($pair, '/pages-populaires', ['taille' => $taille]);
        if (! is_array($reponse['elements'] ?? null)) {
            $this->pairs->echec($pair);
        }

        $elements = array_map(fn (array $p): array => [
            'bibliotheque' => (string) ($p['bibliotheque'] ?? $identifiant),
            'adresse' => (string) ($p['adresse'] ?? ''),
            'score' => (int) ($p['score'] ?? 0),
        ], array_values(array_filter($reponse['elements'], 'is_array')));

        return response()->json(['elements' => array_slice($this->filtre->filtrerPages($elements), 0, $taille)]);
    }

    private function estLocale(string $identifiant): bool
    {
        return $identifiant === config('bibliotheque.identifiant');
    }

    private function pair(string $identifiant): Bibliotheque
    {
        $pair = Bibliotheque::query()->pairs()->whereNotNull('url')->where('identifiant', $identifiant)->first();
        if ($pair === null) {
            throw ErreurApi::une(404, 'ERR_UNKNOWN_LIBRARY', 'identifiant', 'Cette bibliothèque ne fait pas partie du réseau.');
        }

        return $pair;
    }
}
