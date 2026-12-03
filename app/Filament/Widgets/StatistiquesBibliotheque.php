<?php

namespace App\Filament\Widgets;

use App\Services\Babel\Statistiques;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** A11 : les chiffres clés de la bibliothèque, avec la tendance des 14 derniers jours. */
class StatistiquesBibliotheque extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Statistiques';

    protected function getStats(): array
    {
        $stats = app(Statistiques::class);
        $comptes = $stats->comptes();
        $activite = $stats->activite(14);
        $aujourdhui = end($activite) ?: ['pages_lues' => 0, 'recherches' => 0];
        $totaux = $stats->totaux();
        $signalements = $stats->signalements();
        $actifs = $stats->membresActifs();

        return [
            Stat::make('Comptes', $comptes['total'])
                ->description("{$comptes['nouveaux']} nouveau(x) en 30 j · {$comptes['admins']} admin · {$comptes['suspendus']} suspendu(s)")
                ->url(route('filament.admin.resources.comptes.index')),
            Stat::make('Membres actifs', $actifs)
                ->description('se sont servis de leur compte en '.Statistiques::JOURS_ACTIF.' j')
                ->color($actifs > 0 ? 'success' : 'gray'),
            Stat::make('Pages lues aujourd\'hui', $aujourdhui['pages_lues'])
                ->description(number_format($totaux['pages_lues'], 0, ',', ' ').' depuis l\'ouverture')
                ->chart(self::courbe($activite, 'pages_lues'))
                ->color('primary'),
            Stat::make('Recherches aujourd\'hui', $aujourdhui['recherches'])
                ->description(number_format($totaux['recherches'], 0, ',', ' ').' depuis l\'ouverture')
                ->chart(self::courbe($activite, 'recherches'))
                ->color('info'),
            Stat::make('Signalements à traiter', $signalements['en_attente'])
                ->description("{$signalements['traites']} masqué(s) · {$signalements['rejetes']} rejeté(s)")
                ->color($signalements['en_attente'] > 0 ? 'warning' : 'success')
                ->url(route('filament.admin.resources.signalements.index')),
        ];
    }

    /**
     * La petite courbe d'une case : un compteur, jour par jour.
     *
     * @param  array<string, array{pages_lues: int, recherches: int}>  $activite
     * @return list<float>
     */
    private static function courbe(array $activite, string $compteur): array
    {
        return array_values(array_map(fn (array $jour): float => $jour[$compteur], $activite));
    }
}
