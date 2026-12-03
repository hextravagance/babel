<?php

namespace App\Policies;

use App\Models\MarquePage;
use App\Models\User;

/**
 * Seul l'auteur voit, modifie et supprime un marque-page. Pour un autre membre, les contrôleurs répondent 404
 * (et non 403), comme le veut le contrat : la ressource d'un autre ne doit pas laisser deviner qu'elle existe.
 */
class MarquePagePolicy
{
    public function view(User $user, MarquePage $marquePage): bool
    {
        return $this->estAuteur($user, $marquePage);
    }

    public function update(User $user, MarquePage $marquePage): bool
    {
        return $this->estAuteur($user, $marquePage);
    }

    public function delete(User $user, MarquePage $marquePage): bool
    {
        return $this->estAuteur($user, $marquePage);
    }

    private function estAuteur(User $user, MarquePage $marquePage): bool
    {
        return $marquePage->user_id === $user->id;
    }
}
