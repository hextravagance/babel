<?php

namespace App\Services\Babel;

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Les décisions de l'administrateur depuis le back-office : comptes (A2) et signalements (A4).
 */
final class Moderation
{
    /** A2 : un compte suspendu ne se connecte plus, et ses sessions ouvertes sont fermées. */
    public function suspendre(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill(['suspendu_le' => now()])->save();
            $user->tokens()->delete();
        });
    }

    public function retablirCompte(User $user): void
    {
        $user->forceFill(['suspendu_le' => null])->save();
    }

    /** A4 : masque le contenu signalé ; tous ses signalements en attente sont traités. */
    public function masquer(Signalement $signalement): void
    {
        $this->changerVisibilite($signalement, masque: true);
    }

    /** A4 : rétablit le contenu signalé ; tous ses signalements en attente sont traités. */
    public function retablir(Signalement $signalement): void
    {
        $this->changerVisibilite($signalement, masque: false);
    }

    /** A4 : le signalement est rejeté, le contenu reste tel quel. */
    public function rejeter(Signalement $signalement): void
    {
        $signalement->forceFill(['statut' => 'rejete'])->save();
    }

    /** Ce que l'administrateur lit pour décider : le contenu signalé, en une ligne. */
    public function apercu(Signalement $signalement): string
    {
        $cible = $signalement->cible();

        return match (true) {
            $cible instanceof Annotation => '« '.mb_strimwidth($cible->contenu, 0, 120, '…').' »',
            $cible instanceof Collection => 'Collection « '.$cible->nom.' »',
            $cible instanceof LienCourt => 'Lien court vers '.($cible->type === 'collection' ? 'la collection '.$cible->collection_id : $cible->adresse),
            default => '(contenu supprimé)',
        };
    }

    public function estMasque(Signalement $signalement): bool
    {
        $cible = $signalement->cible();

        return match (true) {
            $cible instanceof Annotation, $cible instanceof Collection => $cible->masquee,
            $cible instanceof LienCourt => $cible->masque,
            default => false,
        };
    }

    private function changerVisibilite(Signalement $signalement, bool $masque): void
    {
        DB::transaction(function () use ($signalement, $masque) {
            $cible = $signalement->cible();
            if ($cible instanceof LienCourt) {
                $cible->forceFill(['masque' => $masque])->save();
            } elseif ($cible !== null) {
                $cible->forceFill(['masquee' => $masque])->save();
            }

            Signalement::query()
                ->where('cible_type', $signalement->cible_type)
                ->where('cible_id', $signalement->cible_id)
                ->where(fn ($q) => $q->where('statut', 'en_attente')->orWhere('id', $signalement->id))
                ->update(['statut' => 'traite']);
        });
    }
}
