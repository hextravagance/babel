<?php

namespace App\Policies;

use App\Models\Annotation;
use App\Models\User;

/**
 * Seul l'auteur voit, modifie et supprime une annotation. Pour un autre membre, les contrôleurs répondent 404
 * (et non 403), comme le veut le contrat : la ressource d'un autre ne doit pas laisser deviner qu'elle existe.
 */
class AnnotationPolicy
{
    public function view(User $user, Annotation $annotation): bool
    {
        return $this->estAuteur($user, $annotation);
    }

    public function update(User $user, Annotation $annotation): bool
    {
        return $this->estAuteur($user, $annotation);
    }

    public function delete(User $user, Annotation $annotation): bool
    {
        return $this->estAuteur($user, $annotation);
    }

    private function estAuteur(User $user, Annotation $annotation): bool
    {
        return $annotation->user_id === $user->id;
    }
}
