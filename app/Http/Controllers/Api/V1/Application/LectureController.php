<?php

namespace App\Http\Controllers\Api\V1\Application;

use App\Exceptions\ErreurApi;
use App\Models\Annotation;
use App\Models\MarquePage;
use App\Models\Vote;
use App\Services\Babel\FiltreTextesBannis;
use App\Services\Babel\PairClient;
use App\Models\Bibliotheque;
use App\Support\Babel\Adresses;
use App\Support\Babel\Entree;
use App\Support\Babel\Presentation;
use App\Support\Babel\Score;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LectureController
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly Adresses $adresses,
        private readonly PairClient $pairs,
        private readonly FiltreTextesBannis $filtre,
    ) {}

    /** F7, V9 : une page au hasard, chaque page ayant la même chance. */
    public function hasard(): JsonResponse
    {
        $alphabet = Moteur::ALPHABET;
        $texte = '';
        for ($i = 0; $i < Moteur::LONGUEUR_PAGE; $i++) {
            $texte .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return response()->json([
            'bibliotheque' => $this->adresses->locale(),
            'adresse' => $this->moteur->chercher($texte, 'page'),
        ]);
    }

    /** V1, V14, V16, M7, M13 : la page et tout ce qui l'entoure, en une seule réponse. */
    public function page(Request $request, string $adresse): JsonResponse
    {
        // L'adresse est contrôlée avant tout appel réseau (F5) : les bornes sont les mêmes partout.
        $this->adresses->validerPage($adresse);
        $bibliotheque = $this->adresses->bibliotheque($request->query('bibliotheque'));
        $lecteur = $request->user('sanctum');

        $texte = $this->adresses->estLocale($bibliotheque)
            ? $this->moteur->lire($adresse)
            : $this->lireChezLePair($bibliotheque, $adresse);

        $marquee = $this->filtre->texteMarque($texte);

        $annotations = Annotation::query()->with('user')
            ->where('bibliotheque', $bibliotheque)->where('adresse', $adresse)
            ->where(function ($q) use ($lecteur, $marquee) {
                if (! $marquee) {
                    $q->where(fn ($p) => $p->where('est_publique', true)->where('masquee', false));
                }
                if ($lecteur !== null) {
                    $q->orWhere('user_id', $lecteur->id);
                }
                if ($marquee && $lecteur === null) {
                    $q->whereRaw('1 = 0');
                }
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get();

        $marquePage = $lecteur === null ? null : MarquePage::query()
            ->where('user_id', $lecteur->id)->where('bibliotheque', $bibliotheque)->where('adresse', $adresse)->first();

        $vote = $lecteur === null ? null : Vote::query()
            ->where('user_id', $lecteur->id)->where('bibliotheque', $bibliotheque)->where('adresse', $adresse)->first();

        return response()->json([
            'bibliotheque' => $bibliotheque,
            'adresse' => $adresse,
            'adresse_livre' => Adresses::livreDe($adresse),
            'texte' => $texte,
            'score' => Score::de($bibliotheque, $adresse),
            'mon_vote' => $vote?->valeur === null ? null : (int) $vote->valeur,
            'marque_page' => $marquePage === null ? null : ['id' => (string) $marquePage->id, 'titre' => $marquePage->titre],
            'annotations' => $annotations->map(fn (Annotation $a): array => Presentation::annotation($a, $lecteur, $this->filtre, $marquee))->all(),
        ]);
    }

    /** M7 : un seul vote par membre et par page ; voter à nouveau remplace. */
    public function voter(Request $request, string $adresse): JsonResponse
    {
        $this->adresses->validerPage($adresse);
        $bibliotheque = $this->adresses->bibliotheque($request->query('bibliotheque'));
        $donnees = Entree::valider($request, ['valeur' => ['required', 'integer', 'in:1,-1']]);

        Vote::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'bibliotheque' => $bibliotheque, 'adresse' => $adresse],
            ['valeur' => (int) $donnees['valeur']],
        );

        return $this->etatVote($request, $bibliotheque, $adresse);
    }

    /** M7 : sans vote, la réponse est la même. */
    public function retirerVote(Request $request, string $adresse): JsonResponse
    {
        $this->adresses->validerPage($adresse);
        $bibliotheque = $this->adresses->bibliotheque($request->query('bibliotheque'));

        Vote::query()->where('user_id', $request->user()->id)->where('bibliotheque', $bibliotheque)->where('adresse', $adresse)->delete();

        return $this->etatVote($request, $bibliotheque, $adresse);
    }

    private function etatVote(Request $request, string $bibliotheque, string $adresse): JsonResponse
    {
        $vote = Vote::query()->where('user_id', $request->user()->id)->where('bibliotheque', $bibliotheque)->where('adresse', $adresse)->first();

        return response()->json([
            'bibliotheque' => $bibliotheque,
            'adresse' => $adresse,
            'mon_vote' => $vote === null ? null : (int) $vote->valeur,
            'score' => Score::de($bibliotheque, $adresse),
        ]);
    }

    /** Lit la page chez son pair (GET /pages/{adresse}) et vérifie la réponse contre le contrat. */
    private function lireChezLePair(string $identifiant, string $adresse): string
    {
        $pair = Bibliotheque::query()->where('identifiant', $identifiant)->firstOrFail();
        $reponse = $this->pairs->get($pair, '/pages/'.rawurlencode($adresse));

        $texte = $reponse['texte'] ?? null;
        if (! is_string($texte) || preg_match('/^[a-z ,.]{3200}$/', $texte) !== 1 || ($reponse['adresse'] ?? null) !== $adresse) {
            $this->pairs->echec($pair);
        }

        return $texte;
    }
}