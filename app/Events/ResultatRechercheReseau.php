<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * V15 : un pair a répondu à une recherche réseau, ou a échoué. Événement `resultat` du canal public
 * `recherche-reseau.{identifiant}` (schéma EvenementResultat du contrat). Envoyé tout de suite, sans
 * file d'attente : la tâche qui interroge le pair tourne déjà après la réponse HTTP.
 */
final class ResultatRechercheReseau implements ShouldBroadcastNow
{
    /**
     * @param  array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}  $resultat
     */
    public function __construct(
        public readonly string $identifiant,
        public readonly array $resultat,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel('recherche-reseau.'.$this->identifiant);
    }

    public function broadcastAs(): string
    {
        return 'resultat';
    }

    /** @return array{identifiant: string, resultat: array<string, ?string>} */
    public function broadcastWith(): array
    {
        return ['identifiant' => $this->identifiant, 'resultat' => $this->resultat];
    }
}
