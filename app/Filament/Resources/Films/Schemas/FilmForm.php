<?php

namespace App\Filament\Resources\Films\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class FilmForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('titre')
                    ->required()
                    ->maxLength(255),
                TextInput::make('annee')
                    ->label('Année')
                    ->required()
                    ->numeric()
                    ->minValue(1888),
                TextInput::make('duree')
                    ->label('Durée')
                    ->required()
                    ->numeric()
                    ->suffix('min'),
                Select::make('genres')
                    ->relationship('genres', 'nom')
                    ->multiple()
                    ->preload(),
                Textarea::make('synopsis')
                    ->required()
                    ->columnSpanFull(),
                FileUpload::make('affiche')
                    ->image()
                    ->disk('public')
                    ->directory('affiches'),
                Toggle::make('publie')
                    ->label('Publié')
                    ->default(true),
            ]);
    }
}