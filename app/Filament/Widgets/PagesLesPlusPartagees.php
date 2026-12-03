<?php

namespace App\Filament\Widgets;

use App\Models\Adresse;
use App\Services\Babel\Statistiques;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** A11 : les pages les plus partagées, par lien court ou dans une collection publique. */
class PagesLesPlusPartagees extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pages les plus partagées')
            ->query(fn () => app(Statistiques::class)->pagesLesPlusPartagees())
            ->paginated([10])
            ->columns([
                TextColumn::make('adresse')->label('Adresse')->fontFamily('mono')
                    ->state(fn (Adresse $adresse): string => $adresse->ecriture())
                    ->description(fn (Adresse $adresse): string => $adresse->estLocale() ? 'chez nous' : 'chez '.$adresse->identifiantBibliotheque())
                    ->limit(48)->tooltip(fn (Adresse $adresse): string => $adresse->ecriture()),
                TextColumn::make('liens_count')->label('Liens courts')->numeric(),
                TextColumn::make('collections_count')->label('Dans des collections publiques')->numeric(),
                TextColumn::make('visites')->label('Visites des liens')->numeric()->placeholder('0'),
                TextColumn::make('texte_banni_id')->label('')->badge()->color('danger')
                    ->formatStateUsing(fn (): string => 'texte banni')->placeholder(''),
            ])
            ->emptyStateHeading('Aucune page partagée pour l\'instant');
    }
}
