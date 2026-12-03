<?php

namespace App\Policies;

use App\Models\Recherche;
use App\Models\User;

/**
 * Seul l'auteur voit, modifie et supprime une recherche de l'historique. Pour un autre membre, les contrôleurs répondent 404
 * (et non 403), comme le veut le contrat : la ressource d'un autre ne doit pas laisser deviner qu'elle existe.
 */
class RecherchePolicy
{
    public function view(User $user, Recherche $recherche): bool
    {
        return $this->estAuteur($user, $recherche);
    }

    public function update(User $user, Recherche $recherche): bool
    {
        return $this->estAuteur($user, $recherche);
    }

    public function delete(User $user, Recherche $recherche): bool
    {
        return $this->estAuteur($user, $recherche);
    }

    private function estAuteur(User $user, Recherche $recherche): bool
    {
        return $recherche->user_id === $user->id;
    }
}
