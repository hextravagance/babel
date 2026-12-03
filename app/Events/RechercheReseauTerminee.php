<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * V15 : toutes les tâches d'une recherche réseau sont finies. Événement `terminee` du canal public
 * `recherche-reseau.{identifiant}` (schéma EvenementTerminee du contrat), pour le bilan
 * « 7 pairs sur 9 ont répondu ».
 */
final class RechercheReseauTerminee implements ShouldBroadcastNow
{
    /**
     * @param  list<string>  $absents  les pairs sans réponse, occupés ou hors ligne
     */
    public function __construct(
        public readonly string $identifiant,
        public readonly int $interroges,
        public readonly int $ontRepondu,
        public readonly array $absents,
    ) {}

    /**
     * Le bilan d'une recherche à partir de son état (celui que lit GET /app/recherches-reseau/{id}).
     *
     * @param  array<string, mixed>  $etat
     */
    public static function depuis(array $etat): self
    {
        $resultats = is_array($etat['resultats'] ?? null) ? $etat['resultats'] : [];
        $sansReponse = [];
        $ontRepondu = 0;
        foreach ($resultats as $resultat) {
            if (($resultat['statut'] ?? null) === 'trouve') {
                $ontRepondu++;
            } elseif (is_string($resultat['bibliotheque'] ?? null)) {
                $sansReponse[] = $resultat['bibliotheque'];
            }
        }
        $horsLigne = array_values(array_filter(is_array($etat['absents'] ?? null) ? $etat['absents'] : [], 'is_string'));

        return new self(
            (string) $etat['identifiant'],
            is_array($etat['interroges'] ?? null) ? count($etat['interroges']) : 0,
            $ontRepondu,
            [...$horsLigne, ...$sansReponse],
        );
    }

    public function broadcastOn(): Channel
    {
        return new Channel('recherche-reseau.'.$this->identifiant);
    }

    public function broadcastAs(): string
    {
        return 'terminee';
    }

    /** @return array{identifiant: string, interroges: int, ont_repondu: int, absents: list<string>} */
    public function broadcastWith(): array
    {
        return [
            'identifiant' => $this->identifiant,
            'interroges' => $this->interroges,
            'ont_repondu' => $this->ontRepondu,
            'absents' => $this->absents,
        ];
    }
}
