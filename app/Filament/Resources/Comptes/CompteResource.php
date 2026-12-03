<?php

namespace App\Filament\Resources\Comptes;

use App\Filament\Resources\Comptes\Pages\ManageComptes;
use App\Models\User;
use App\Services\Babel\Moderation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** A2 : les comptes des membres ; l'administrateur suspend ou rétablit un compte. */
class CompteResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'compte';

    protected static ?string $pluralModelLabel = 'comptes';

    protected static ?string $navigationLabel = 'Comptes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false; // on s'inscrit soi-même (V19), l'administrateur ne crée pas de comptes
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Pseudo')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Rôle')->badge()
                    ->state(fn (User $user): string => $user->isAdmin() ? 'admin' : 'membre'),
                TextColumn::make('suspendu_le')->label('Suspendu le')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label('Inscrit le')->dateTime('d/m/Y')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('suspendu_le')->label('Suspendu')->nullable(),
            ])
            ->recordActions([
                Action::make('suspendre')
                    ->label('Suspendre')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Le membre ne pourra plus se connecter, et ses sessions ouvertes sont fermées.')
                    ->visible(fn (User $user): bool => ! $user->estSuspendu() && ! $user->isAdmin())
                    ->action(function (User $user): void {
                        app(Moderation::class)->suspendre($user);
                        Notification::make()->title('Compte suspendu')->success()->send();
                    }),
                Action::make('retablir')
                    ->label('Rétablir')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->requiresConfirmation()
                    ->visible(fn (User $user): bool => $user->estSuspendu())
                    ->action(function (User $user): void {
                        app(Moderation::class)->retablirCompte($user);
                        Notification::make()->title('Compte rétabli')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageComptes::route('/'),
        ];
    }
}
