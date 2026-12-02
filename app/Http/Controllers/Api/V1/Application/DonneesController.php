<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Jobs\ConvertirAdresses;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\ImportEtat;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Vote;
use App\Services\Babel\ValidationImport;
use App\Support\Babel\Presentation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DonneesController
{
    private const OCTETS_MAX = 10485760;

    /** M11 : le fichier d'export au format commun babel-export/v1, à télécharger. */
    public function exporter(Request $request): JsonResponse
    {
        $user = $request->user();
        $local = (string) config('bibliotheque.identifiant');
        $date = fn ($d) => Presentation::date($d);

        $collections = Collection::query()->with('pages')->where('user_id', $user->id)->orderBy('id')->get();
        $indices = $collections->pluck('id')->flip()->map(fn ($i) => (int) $i)->all();

        $export = [
            'format' => 'babel-export/v1',
            'exporte_le' => now()->toIso8601String(),
            'bibliotheque' => $local,
            'profil' => ['pseudo' => $user->name, 'email' => $user->email, 'cree_le' => $date($user->created_at)],
            'marque_pages' => MarquePage::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (MarquePage $m) => [
                'bibliotheque' => $m->bibliotheque, 'adresse' => $m->adresse, 'titre' => $m->titre, 'cree_le' => $date($m->created_at),
            ])->all(),
            'collections' => $collections->map(fn (Collection $c) => [
                'nom' => $c->nom,
                'description' => (string) $c->description,
                'est_publique' => $c->publique,
                'pages' => $c->pages->map(fn ($p) => ['position' => (int) $p->position, 'bibliotheque' => $p->bibliotheque, 'adresse' => $p->adresse])->all(),
                'cree_le' => $date($c->created_at),
            ])->all(),
            'annotations' => Annotation::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Annotation $a) => [
                'bibliotheque' => $a->bibliotheque, 'adresse' => $a->adresse, 'contenu' => $a->contenu,
                'est_publique' => $a->est_publique, 'cree_le' => $date($a->created_at), 'maj_le' => $date($a->updated_at),
            ])->all(),
            'votes' => Vote::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Vote $v) => Presentation::vote($v))->all(),
            'recherches' => Recherche::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Recherche $r) => [
                'texte' => $r->texte, 'mode' => $r->mode, 'portee' => $r->portee, 'cree_le' => $date($r->created_at),
            ])->all(),
            'liens_courts' => LienCourt::query()->where('user_id', $user->id)->orderBy('id')->get()
                // Un lien vers une collection d'un autre membre n'a pas d'indice dans ce fichier : on l'écarte.
                ->filter(fn (LienCourt $l) => $l->type !== 'collection' || isset($indices[$l->collection_id]))
                ->map(fn (LienCourt $l) => [
                    'slug' => $l->slug,
                    'cible' => $l->type === 'collection'
                        ? ['type' => 'collection', 'collection' => $indices[$l->collection_id]]
                        : ['type' => 'adresse', 'bibliotheque' => $l->bibliotheque, 'adresse' => $l->adresse],
                    'passage' => $l->passage,
                    'visites' => (int) $l->visites,
                    'expire_le' => $date($l->expire_le),
                    'cree_le' => $date($l->created_at),
                ])->values()->all(),
        ];

        return response()->json($export)->header(
            'Content-Disposition',
            sprintf('attachment; filename="babel-export-%s-%s.json"', $local, now()->format('Y-m-d')),
        );
    }

    /** M12 : vérifie tout le fichier, puis recrée marque-pages, collections et annotations (privées). */
    public function importer(Request $request, ValidationImport $validation): JsonResponse
    {
        $brut = $request->getContent();
        if (strlen($brut) > self::OCTETS_MAX) {
            throw ErreurApi::une(422, 'ERR_INVALID_IMPORT', 'fichier', 'Le fichier dépasse 10 Mo.');
        }

        $fichier = json_decode($brut, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ErreurApi::une(422, 'ERR_INVALID_IMPORT', 'fichier', "Le fichier n'est pas du JSON valide.");
        }

        $erreurs = $validation->erreurs($fichier);
        if ($erreurs !== []) {
            throw new ErreurApi(422, $erreurs);
        }

        $user = $request->user();
        $local = (string) config('bibliotheque.identifiant');
        $compte = ['marque_pages' => 0, 'collections' => 0, 'annotations' => 0];
        $fusionnes = 0;
        $aConvertir = 0;

        DB::transaction(function () use ($fichier, $user, $local, &$compte, &$fusionnes, &$aConvertir) {
            foreach ($fichier['marque_pages'] as $m) {
                $existant = MarquePage::query()->where('user_id', $user->id)->where('bibliotheque', $m['bibliotheque'])->where('adresse', $m['adresse'])->first();
                if ($existant !== null) {
                    $fusionnes++; // déjà présent : fusionné au lieu d'être recréé (règle 20)
                    if ($existant->titre === null && $m['titre'] !== null) {
                        $existant->update(['titre' => mb_substr($m['titre'], 0, 100)]);
                    }

                    continue;
                }
                $etranger = $m['bibliotheque'] !== $local;
                $marque = new MarquePage(['user_id' => $user->id, 'bibliotheque' => $m['bibliotheque'], 'adresse' => $m['adresse'],
                    'titre' => $m['titre'] === null ? null : mb_substr($m['titre'], 0, 100), 'a_convertir' => $etranger]);
                $marque->created_at = CarbonImmutable::parse($m['cree_le']);
                $marque->save();
                $compte['marque_pages']++;
                $aConvertir += $etranger ? 1 : 0;
            }

            foreach ($fichier['collections'] as $c) {
                $collection = Collection::create([
                    'user_id' => $user->id,
                    'nom' => mb_substr($c['nom'], 0, 100),
                    'description' => mb_substr($c['description'], 0, 1000),
                    'publique' => false, // elle arrive privée
                ]);
                // Les pages reprennent l'ordre de leurs positions d'origine, renumérotées à partir de 1
                $pages = $c['pages'];
                usort($pages, fn (array $a, array $b): int => $a['position'] <=> $b['position']);
                foreach ($pages as $i => $p) {
                    $etranger = $p['bibliotheque'] !== $local;
                    CollectionPage::create(['collection_id' => $collection->id, 'position' => $i + 1,
                        'bibliotheque' => $p['bibliotheque'], 'adresse' => $p['adresse'], 'a_convertir' => $etranger]);
                    $aConvertir += $etranger ? 1 : 0;
                }
                $compte['collections']++;
            }

            foreach ($fichier['annotations'] as $a) {
                $etranger = $a['bibliotheque'] !== $local;
                Annotation::create(['user_id' => $user->id, 'bibliotheque' => $a['bibliotheque'], 'adresse' => $a['adresse'],
                    'contenu' => $a['contenu'], 'est_publique' => false, 'a_convertir' => $etranger]);
                $compte['annotations']++;
                $aConvertir += $etranger ? 1 : 0;
            }
        });

        ImportEtat::query()->updateOrCreate(['user_id' => $user->id], ['derniere_tentative_le' => null]);
        if ($aConvertir > 0) {
            ConvertirAdresses::dispatch($user->id)->afterResponse();
        }

        return response()->json(['importes' => $compte, 'fusionnes' => $fusionnes, 'a_convertir' => $aConvertir], 202);
    }

    /** M12 : combien d'adresses importées restent à convertir. */
    public function etatImport(Request $request): JsonResponse
    {
        $id = $request->user()->id;

        $reste = MarquePage::query()->where('user_id', $id)->where('a_convertir', true)->count()
            + Annotation::query()->where('user_id', $id)->where('a_convertir', true)->count()
            + CollectionPage::query()->where('a_convertir', true)->whereIn('collection_id', Collection::query()->where('user_id', $id)->select('id'))->count();

        return response()->json([
            'a_convertir' => $reste,
            'derniere_tentative_le' => Presentation::date(ImportEtat::query()->where('user_id', $id)->first()?->derniere_tentative_le),
        ]);
    }
}
