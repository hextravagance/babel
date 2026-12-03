<?php

namespace App\Services\Babel;

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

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

    /**
     * A2 : supprime un compte et ses données, comme le membre le ferait lui-même (M10) : ses
     * signalements restent, sans auteur, et ceux qu'il a traités gardent leur décision (règle 19).
     * Un administrateur se rétrograde d'abord ; on ne supprime pas son propre compte ici.
     *
     * @throws RuntimeException
     */
    public function supprimer(User $user, User $admin): void
    {
        if ($user->is($admin)) {
            throw new RuntimeException('Vous ne pouvez pas supprimer votre propre compte depuis le back-office.');
        }
        if ($user->isAdmin()) {
            throw new RuntimeException('Ce compte est administrateur : rétrogradez-le d\'abord.');
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });
    }

    /**
     * A3 : promeut un membre administrateur, pour partager la modération. Il entre au back-office
     * à sa prochaine page. Un compte suspendu doit d'abord être rétabli.
     *
     * @throws RuntimeException
     */
    public function promouvoir(User $user): void
    {
        if ($user->estSuspendu()) {
            throw new RuntimeException('Ce compte est suspendu : rétablissez-le avant de le promouvoir.');
        }

        $user->forceFill(['role' => 'admin'])->save();
    }

    /**
     * A3, en retour : un administrateur redevient membre. La bibliothèque garde toujours au moins un
     * administrateur, et personne ne se retire ses propres droits par mégarde.
     *
     * @throws RuntimeException
     */
    public function retrograder(User $user, User $admin): void
    {
        if ($user->is($admin)) {
            throw new RuntimeException('Vous ne pouvez pas retirer vos propres droits : demandez à un autre administrateur.');
        }
        if (User::query()->where('role', 'admin')->count() <= 1) {
            throw new RuntimeException('C\'est le dernier administrateur : promouvez-en un autre d\'abord.');
        }

        $user->forceFill(['role' => 'membre'])->save();
    }

    /** A4 : masque le contenu signalé ; tous ses signalements en attente sont traités, par cet administrateur. */
    public function masquer(Signalement $signalement, User $admin): void
    {
        $this->changerVisibilite($signalement, $admin, masque: true);
    }

    /** A4 : rétablit le contenu signalé ; tous ses signalements en attente sont traités. */
    public function retablir(Signalement $signalement, User $admin): void
    {
        $this->changerVisibilite($signalement, $admin, masque: false);
    }

    /** A4 : le signalement est rejeté, le contenu reste tel quel. */
    public function rejeter(Signalement $signalement, User $admin): void
    {
        $signalement->forceFill(['statut' => 'rejete', 'traite_par_id' => $admin->id, 'traite_le' => now()])->save();
    }

    /** Ce que l'administrateur lit pour décider : le contenu signalé, en une ligne. */
    public function apercu(Signalement $signalement): string
    {
        $cible = $signalement->cible();

        return match (true) {
            $cible instanceof Annotation => '« '.mb_strimwidth($cible->contenu, 0, 120, '…').' »',
            $cible instanceof Collection => 'Collection « '.$cible->nom.' »',
            $cible instanceof LienCourt => 'Lien court vers '.($cible->adresse === null ? 'la collection '.$cible->collection_id : $cible->adresse->ecriture()),
            default => '(contenu supprimé)',
        };
    }

    public function estMasque(Signalement $signalement): bool
    {
        return $signalement->cible()?->masque_le !== null;
    }

    /** Masquer, c'est dater ; rétablir, c'est remettre la date à nul. Le signalement garde qui a décidé, et quand (règle 14). */
    private function changerVisibilite(Signalement $signalement, User $admin, bool $masque): void
    {
        DB::transaction(function () use ($signalement, $admin, $masque) {
            $signalement->cible()?->forceFill(['masque_le' => $masque ? now() : null])->save();

            $colonne = Signalement::TYPES[$signalement->type()];
            Signalement::query()
                ->where($colonne, $signalement->getAttribute($colonne))
                ->where(fn ($q) => $q->where('statut', 'en_attente')->orWhere('id', $signalement->id))
                ->update(['statut' => 'traite', 'traite_par_id' => $admin->id, 'traite_le' => now()]);
        });
    }
}
