<?php

namespace App\Policies;

use App\Models\Collection;
use App\Models\User;

/**
 * Seul l'auteur voit, modifie et supprime une collection. Pour un autre membre, les contrôleurs répondent 404
 * (et non 403), comme le veut le contrat : la ressource d'un autre ne doit pas laisser deviner qu'elle existe.
 */
class CollectionPolicy
{
    public function view(User $user, Collection $collection): bool
    {
        return $this->estAuteur($user, $collection);
    }

    public function update(User $user, Collection $collection): bool
    {
        return $this->estAuteur($user, $collection);
    }

    public function delete(User $user, Collection $collection): bool
    {
        return $this->estAuteur($user, $collection);
    }

    private function estAuteur(User $user, Collection $collection): bool
    {
        return $collection->user_id === $user->id;
    }
}
