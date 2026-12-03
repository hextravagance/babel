<?php

namespace App\Services\Babel;

use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Signalement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A11 : les statistiques de la bibliothèque. Tout se calcule à partir de ce qui est déjà stocké ;
 * les pages lues et les recherches viennent des compteurs du jour (règle 21), jamais d'un journal
 * de ce que chacun a lu ou cherché.
 */
final class Statistiques
{
    /** Un membre est actif s'il s'est servi de son compte dans cette fenêtre. */
    public const JOURS_ACTIF = 30;

    /** @return array{total: int, admins: int, suspendus: int, nouveaux: int} */
    public function comptes(): array
    {
        $depuis = now()->subDays(self::JOURS_ACTIF);

        return [
            'total' => User::query()->count(),
            'admins' => User::query()->where('role', 'admin')->count(),
            'suspendus' => User::query()->whereNotNull('suspendu_le')->count(),
            'nouveaux' => User::query()->where('created_at', '>=', $depuis)->count(),
        ];
    }

    /**
     * Les membres non suspendus qui, ces 30 derniers jours, ont utilisé un jeton de l'application,
     * eu une session sur le site, ou publié quelque chose (marque-page, vote, annotation, collection,
     * lien court). On ne retient aucune date de connexion de plus pour le savoir.
     */
    public function membresActifs(): int
    {
        $depuis = now()->subDays(self::JOURS_ACTIF);

        $traces = DB::table('personal_access_tokens')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where('last_used_at', '>=', $depuis)
            ->select('tokenable_id as user_id')
            ->union(DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', $depuis->getTimestamp())->select('user_id'));
        foreach (['marque_pages', 'votes', 'annotations', 'collections', 'liens_courts'] as $table) {
            $traces->union(DB::table($table)->whereNotNull('user_id')->where('created_at', '>=', $depuis)->select('user_id'));
        }

        return User::query()->whereNull('suspendu_le')->whereIn('id', $traces)->count();
    }

    /**
     * Les compteurs des derniers jours, du plus ancien à aujourd'hui ; un jour sans activité vaut zéro.
     *
     * @return array<string, array{pages_lues: int, recherches: int}> jour (Y-m-d) => compteurs
     */
    public function activite(int $jours = 30): array
    {
        $debut = CarbonImmutable::today()->subDays($jours - 1);
        $lignes = ActiviteJour::query()->where('jour', '>=', $debut->toDateString())->get()->keyBy('jour');

        $activite = [];
        for ($i = 0; $i < $jours; $i++) {
            $jour = $debut->addDays($i)->toDateString();
            $ligne = $lignes->get($jour);
            $activite[$jour] = ['pages_lues' => (int) $ligne?->pages_lues, 'recherches' => (int) $ligne?->recherches];
        }

        return $activite;
    }

    /** @return array{pages_lues: int, recherches: int} depuis l'ouverture */
    public function totaux(): array
    {
        return [
            'pages_lues' => (int) ActiviteJour::query()->sum('pages_lues'),
            'recherches' => (int) ActiviteJour::query()->sum('recherches'),
        ];
    }

    /** @return array{en_attente: int, traites: int, rejetes: int} */
    public function signalements(): array
    {
        $parStatut = Signalement::query()->toBase()->selectRaw('statut, count(*) as nombre')->groupBy('statut')->pluck('nombre', 'statut');

        return [
            'en_attente' => (int) ($parStatut['en_attente'] ?? 0),
            'traites' => (int) ($parStatut['traite'] ?? 0),
            'rejetes' => (int) ($parStatut['rejete'] ?? 0),
        ];
    }

    /**
     * Les pages les plus partagées : comptées dans les liens courts encore visibles et dans les
     * collections publiques non masquées. Une page qui revient deux fois dans une collection compte deux fois.
     *
     * @return Builder<Adresse>
     */
    public function pagesLesPlusPartagees(): Builder
    {
        $liens = fn (Builder $q) => $q->whereNull('masque_le');
        $collections = fn (Builder $q) => $q->whereHas('collection', fn (Builder $c) => $c->where('publique', true)->whereNull('masque_le'));

        return Adresse::query()
            ->withCount(['liensCourts as liens_count' => $liens, 'collectionPages as collections_count' => $collections])
            ->withSum(['liensCourts as visites' => $liens], 'visites')
            ->where(fn (Builder $q) => $q->whereHas('liensCourts', $liens)->orWhereHas('collectionPages', $collections))
            ->orderByRaw('liens_count + collections_count desc')
            ->orderByDesc('visites');
    }
}
