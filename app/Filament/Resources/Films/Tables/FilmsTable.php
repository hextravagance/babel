<?php

namespace App\Filament\Resources\Films\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class FilmsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('affiche')->disk('public'),
                TextColumn::make('titre')->searchable()->sortable(),
                TextColumn::make('annee')->label('Année')->sortable(),
                TextColumn::make('genres.nom')->badge(),
                IconColumn::make('publie')->label('Publié')->boolean(),
            ])
            ->filters([
                SelectFilter::make('genres')
                    ->relationship('genres', 'nom')
                    ->multiple(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}