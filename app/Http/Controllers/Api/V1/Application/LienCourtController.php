<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Api\V1\Reseau\CollectionController;
use App\Http\Controllers\Api\V1\Reseau\Pagination;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Services\Babel\PairClient;
use App\Support\Babel\Adresses;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use App\Support\Babel\Reglages;
use Babel\Moteur\Moteur;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class LienCourtController
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly Adresses $adresses,
        private readonly PairClient $pairs,
    ) {}

    /** V11 : crée un lien court vers une page, un livre ou une collection. Ouvert aux visiteurs. */
    public function store(Request $request): JsonResponse
    {
        $membre = $request->user('sanctum');

        $d = Entree::valider($request, [
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', 'in:adresse,collection'],
            'cible.bibliotheque' => ['sometimes', 'nullable', 'string'],
            'cible.adresse' => ['required_if:cible.type,adresse', 'nullable', 'string'],
            'cible.id' => ['required_if:cible.type,collection', 'nullable', 'string'],
            'passage' => ['sometimes', 'nullable', 'string', 'max:3200'],
            'expire_le' => ['sometimes', 'nullable', 'date'],
        ]);

        $passage = $d['passage'] ?? null;
        $champs = ['user_id' => $membre?->id, 'passage' => $passage];

        if ($d['cible']['type'] === 'collection') {
            if ($passage !== null) {
                throw ErreurApi::parametreInvalide('passage', 'Un passage ne va qu\'avec une page.');
            }
            // Une collection publique et non masquée, ou l'une des siennes (la Policy en décide)
            $collection = ctype_digit($d['cible']['id']) ? Collection::query()->find($d['cible']['id']) : null;
            $visible = $collection !== null
                && (($collection->publique && ! $collection->estMasquee()) || ($membre !== null && $membre->can('view', $collection)));
            if (! $visible) {
                throw ErreurApi::introuvable('id');
            }
            $champs['collection_id'] = $collection->id;
        } else {
            $adresse = $d['cible']['adresse'];
            $niveau = $this->adresses->validerCible($adresse);
            $bibliotheque = $this->adresses->bibliotheque($d['cible']['bibliotheque'] ?? null);

            if ($passage !== null) {
                if ($niveau !== 'page') {
                    throw ErreurApi::parametreInvalide('passage', 'Un passage ne va qu\'avec une page.');
                }
                // F4 `localiser` : le passage doit figurer dans la page.
                if (! str_contains($this->texteDeLaPage($bibliotheque, $adresse), $passage)) {
                    throw ErreurApi::parametreInvalide('passage', 'Ce passage ne figure pas dans la page.');
                }
            }
            // Un lien vers un livre fait vérifier ses 410 pages contre les textes bannis (règle 18, étape 4)
            $champs['adresse_id'] = Adresse::enregistrer($bibliotheque, $adresse)->id;
        }

        $champs['expire_le'] = $this->expiration($d, $membre !== null);
        $champs['slug'] = $this->nouveauSlug();

        return response()->json(Presentation::lienCourt(LienCourt::create($champs)->refresh()), 201);
    }

    /** V12 : résout un lien court et compte une visite. */
    public function show(string $slug): JsonResponse
    {
        $lien = LienCourt::query()->where('slug', $slug)->whereNull('masque_le')->first();
        if ($lien === null) {
            throw ErreurApi::une(404, 'ERR_NOT_FOUND', 'slug', "Cette ressource n'existe pas ou n'est pas visible.");
        }
        if ($lien->estExpire()) {
            throw ErreurApi::une(410, 'ERR_SHORT_LINK_EXPIRED', 'slug', 'Ce lien a expiré.');
        }

        if ($lien->adresse === null) {
            // Même filtrage que GET /collections/{id} ; masquée ou devenue privée, elle répond 404.
            try {
                $collection = app(CollectionController::class)->show((string) $lien->collection_id)->getData(true);
            } catch (ErreurApi) {
                throw ErreurApi::une(404, 'ERR_NOT_FOUND', 'slug', "Cette ressource n'existe pas ou n'est pas visible.");
            }
            $cible = ['type' => 'collection', 'collection' => $collection];
        } else {
            // Une page ou un livre qui contient un texte banni appliqué ne s'ouvre pas pour les autres (règle 18)
            if ($lien->adresse->estMarquee()) {
                throw ErreurApi::une(404, 'ERR_NOT_FOUND', 'slug', "Cette ressource n'existe pas ou n'est pas visible.");
            }
            $ecriture = $lien->adresse->ecriture();
            $cible = [
                'type' => 'adresse',
                'bibliotheque' => $lien->adresse->identifiantBibliotheque(),
                'adresse' => $ecriture,
                'niveau' => $lien->niveau(),
                'adresse_a_ouvrir' => $lien->niveau() === 'livre' ? $ecriture.':1' : $ecriture,
            ];
        }

        $lien->increment('visites');

        return response()->json([
            'slug' => $lien->slug,
            'cible' => $cible,
            'passage' => $lien->passage,
            'expire_le' => Presentation::date($lien->expire_le),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $requete = $request->user()->liensCourts()->orderByDesc('created_at')->orderByDesc('id');

        return response()->json(Pagination::liste($requete, $request, fn (LienCourt $l) => Presentation::lienCourt($l)));
    }

    public function destroy(Request $request, string $slug): Response
    {
        $lien = LienCourt::query()->where('slug', $slug)->first();
        // Celui d'un autre membre (ou d'un visiteur) répond comme un lien inconnu (404)
        if ($lien === null || $request->user()->cannot('delete', $lien)) {
            throw ErreurApi::une(404, 'ERR_NOT_FOUND', 'slug', "Cette ressource n'existe pas ou n'est pas visible.");
        }

        // Les signalements qui le visent partent avec lui (clé étrangère, règle 13).
        $lien->delete();

        return response()->noContent();
    }

    /**
     * Sans compte, le lien expire obligatoirement ; un membre peut le créer sans expiration.
     *
     * @param  array<string, mixed>  $d  les données validées de la demande
     */
    private function expiration(array $d, bool $membre): ?CarbonImmutable
    {
        $maximum = now()->addDays(Reglages::dureeLienVisiteurJours());
        $demande = ($d['expire_le'] ?? null) === null ? null : CarbonImmutable::parse($d['expire_le']);

        if ($demande !== null && $demande->isPast()) {
            throw ErreurApi::parametreInvalide('expire_le', "La date d'expiration doit être dans le futur.");
        }
        if ($membre) {
            return $demande;
        }
        if ($demande === null) {
            return $maximum;
        }
        if ($demande->greaterThan($maximum->addMinute())) {
            throw ErreurApi::parametreInvalide('expire_le', "Sans compte, un lien dure au plus {$maximum->diffInDays(now(), true)} jours.");
        }

        return $demande;
    }

    private function nouveauSlug(): string
    {
        do {
            $slug = Str::random(8);
        } while (LienCourt::query()->where('slug', $slug)->exists());

        return $slug;
    }

    private function texteDeLaPage(string $bibliotheque, string $adresse): string
    {
        if ($this->adresses->estLocale($bibliotheque)) {
            return $this->moteur->lire($adresse);
        }

        $pair = Bibliotheque::query()->pairs()->where('identifiant', $bibliotheque)->firstOrFail();
        $texte = $this->pairs->lire($pair, [$adresse])[$adresse] ?? null;
        if ($texte === null) {
            $this->pairs->echec($pair);
        }

        return $texte;
    }
}
