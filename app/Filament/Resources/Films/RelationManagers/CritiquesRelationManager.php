<?php

namespace App\Filament\Resources\Films\RelationManagers;

use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CritiquesRelationManager extends RelationManager
{
    protected static string $relationship = 'critiques';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('commentaire')
                    ->required()
                    ->maxLength(255),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('commentaire')
            ->columns([
                TextColumn::make('user.name')->label('Membre'),
                TextColumn::make('note')->suffix('/5')->sortable(),
                TextColumn::make('commentaire')->limit(60),
                TextColumn::make('created_at')->label('Publiée le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->recordActions([
                DeleteAction::make(),
            ]);
    }
}
