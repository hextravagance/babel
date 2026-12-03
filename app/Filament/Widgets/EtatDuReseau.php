<?php

namespace App\Filament\Widgets;

use App\Models\TexteBanni;
use App\Services\Babel\EtatReseau;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** A9 : le réseau en un coup d'œil, sur le tableau de bord et en tête de l'écran Réseau. */
class EtatDuReseau extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Réseau';

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $reseau = app(EtatReseau::class)->resume();
        $aExaminer = TexteBanni::query()->where('statut', 'propose')->count();
        $dernier = $reseau['dernier_contact_le'] !== null ? CarbonImmutable::parse($reseau['dernier_contact_le'])->diffForHumans() : 'jamais';

        return [
            Stat::make('Pairs en ligne', "{$reseau['en_ligne']} / {$reseau['connus']}")
                ->description("dernier contact : {$dernier}")
                ->color($reseau['en_ligne'] > 0 ? 'success' : 'gray')
                ->url(route('filament.admin.resources.reseau.index')),
            Stat::make('Pairs hors ligne', $reseau['hors_ligne'])
                ->description('absents de l\'annuaire ou 3 échecs de suite')
                ->color($reseau['hors_ligne'] > 0 ? 'warning' : 'success'),
            Stat::make('Clés changées', $reseau['cles_changees'])
                ->description('leurs adresses ne désignent plus les mêmes textes')
                ->color($reseau['cles_changees'] > 0 ? 'danger' : 'success'),
            Stat::make('Textes bannis à examiner', $aExaminer)
                ->description('relevés chez les pairs')
                ->color($aExaminer > 0 ? 'warning' : 'success')
                ->url(route('filament.admin.resources.textes-bannis.index')),
        ];
    }
}
