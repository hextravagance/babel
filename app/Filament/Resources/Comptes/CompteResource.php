<?php

namespace App\Filament\Resources\Comptes;

use App\Filament\Resources\Comptes\Pages\ManageComptes;
use App\Models\User;
use App\Services\Babel\Moderation;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * A2 : les comptes des membres ; l'administrateur suspend, rétablit ou supprime un compte.
 * A3 : il promeut un membre administrateur pour partager la modération (et peut le rétrograder).
 */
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
                TextColumn::make('name')->label('Pseudo')->searchable()
                    ->description(fn (User $user): ?string => $user->is(Auth::user()) ? 'vous' : null),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Rôle')->badge()->sortable()
                    ->formatStateUsing(fn (string $state): string => $state === 'admin' ? 'Administrateur' : 'Membre')
                    ->color(fn (string $state): string => $state === 'admin' ? 'primary' : 'gray'),
                TextColumn::make('suspendu_le')->label('Suspendu le')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label('Inscrit le')->dateTime('d/m/Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Rôle')->options(['admin' => 'Administrateur', 'membre' => 'Membre']),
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
                ActionGroup::make([
                    Action::make('promouvoir')
                        ->label('Promouvoir administrateur')
                        ->icon(Heroicon::OutlinedShieldCheck)
                        ->color('primary')
                        ->requiresConfirmation()
                        ->modalDescription('Ce membre aura accès à tout le back-office : comptes, signalements, textes bannis, réglages.')
                        ->visible(fn (User $user): bool => ! $user->isAdmin() && ! $user->estSuspendu())
                        ->action(self::decision(fn (Moderation $m, User $user) => $m->promouvoir($user), 'Membre promu administrateur')),
                    Action::make('retrograder')
                        ->label('Retirer les droits d\'administration')
                        ->icon(Heroicon::OutlinedShieldExclamation)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('Il redevient simple membre et perd l\'accès au back-office.')
                        ->visible(fn (User $user): bool => $user->isAdmin() && ! $user->is(Auth::user()))
                        ->action(self::decision(fn (Moderation $m, User $user, User $admin) => $m->retrograder($user, $admin), 'Droits d\'administration retirés')),
                    Action::make('supprimer')
                        ->label('Supprimer le compte')
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Supprimer ce compte ?')
                        ->modalDescription('Ses marque-pages, collections, annotations, votes et liens courts sont supprimés avec lui. Ses signalements restent, sans auteur. C\'est définitif.')
                        ->visible(fn (User $user): bool => ! $user->isAdmin())
                        ->action(self::decision(fn (Moderation $m, User $user, User $admin) => $m->supprimer($user, $admin), 'Compte supprimé')),
                ]),
            ]);
    }

    /**
     * Une décision de l'administrateur connecté : si la règle la refuse, il voit pourquoi.
     *
     * @param  Closure(Moderation, User, User): void  $decision
     */
    private static function decision(Closure $decision, string $succes): Closure
    {
        return function (User $record) use ($decision, $succes): void {
            $admin = Auth::user();
            abort_unless($admin instanceof User, 403);

            try {
                $decision(app(Moderation::class), $record, $admin);
            } catch (RuntimeException $e) {
                Notification::make()->title('Impossible')->body($e->getMessage())->danger()->send();

                return;
            }

            Notification::make()->title($succes)->success()->send();
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageComptes::route('/'),
        ];
    }
}
