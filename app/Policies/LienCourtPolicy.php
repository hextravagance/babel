<?php

namespace App\Policies;

use App\Models\LienCourt;
use App\Models\User;

/**
 * Seul l'auteur voit, modifie et supprime un lien court. Pour un autre membre, les contrôleurs répondent 404
 * (et non 403), comme le veut le contrat : la ressource d'un autre ne doit pas laisser deviner qu'elle existe.
 */
class LienCourtPolicy
{
    public function view(User $user, LienCourt $lienCourt): bool
    {
        return $this->estAuteur($user, $lienCourt);
    }

    public function update(User $user, LienCourt $lienCourt): bool
    {
        return $this->estAuteur($user, $lienCourt);
    }

    public function delete(User $user, LienCourt $lienCourt): bool
    {
        return $this->estAuteur($user, $lienCourt);
    }

    private function estAuteur(User $user, LienCourt $lienCourt): bool
    {
        return $lienCourt->user_id === $user->id;
    }
}
