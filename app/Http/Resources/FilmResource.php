<?php

namespace App\Http\Resources;

use App\Models\Film;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Film */
class FilmResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'slug' => $this->slug,
            'synopsis' => $this->synopsis,
            'annee' => $this->annee,
            'duree' => $this->duree,
            'affiche' => $this->affiche ? asset('storage/'.$this->affiche) : null,
            // présent seulement si le contrôleur a chargé la relation
            'genres' => $this->whenLoaded('genres', fn () => $this->genres->pluck('nom')),
            // présent seulement si le contrôleur a demandé withAvg('critiques', 'note')
            'note_moyenne' => $this->whenAggregated('critiques', 'note', 'avg', fn ($moyenne) => round($moyenne, 1)),
        ];
    }
}