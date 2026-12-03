<?php

namespace App\Filament\Widgets;

use App\Services\Babel\Statistiques;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/** A11 : pages lues et recherches, jour par jour, sur les 30 derniers jours (règle 21). */
class ActiviteBibliotheque extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Activité des 30 derniers jours';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $activite = app(Statistiques::class)->activite(30);

        return [
            'datasets' => [
                ['label' => 'Pages lues', 'data' => array_column($activite, 'pages_lues'), 'borderColor' => '#d97706', 'backgroundColor' => 'rgba(217, 119, 6, 0.15)', 'fill' => true, 'tension' => 0.3],
                ['label' => 'Recherches', 'data' => array_column($activite, 'recherches'), 'borderColor' => '#0284c7', 'backgroundColor' => 'rgba(2, 132, 199, 0.1)', 'fill' => true, 'tension' => 0.3],
            ],
            'labels' => array_map(fn (string $jour): string => CarbonImmutable::parse($jour)->format('d/m'), array_keys($activite)),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
