<?php

namespace App\Filament\Resources\Signalements;

use App\Filament\Resources\Signalements\Pages\ManageSignalements;
use App\Models\Signalement;
use App\Models\User;
use App\Services\Babel\Moderation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * A4 : les signalements des membres et des visiteurs. L'administrateur masque le contenu, le rétablit,
 * ou rejette le signalement. Un contenu masqué n'est plus montré qu'à son auteur.
 */
class SignalementResource extends Resource
{
    protected static ?string $model = Signalement::class;

    protected static ?string $modelLabel = 'signalement';

    protected static ?string $pluralModelLabel = 'signalements';

    protected static ?string $navigationLabel = 'Signalements';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?int $navigationSort = 2;

    private const TYPES = ['annotation' => 'Annotation', 'collection' => 'Collection', 'lien_court' => 'Lien court'];

    private const STATUTS = ['en_attente' => 'En attente', 'traite' => 'Traité', 'rejete' => 'Rejeté'];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $enAttente = Signalement::query()->where('statut', 'en_attente')->count();

        return $enAttente > 0 ? (string) $enAttente : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'traitePar', 'annotation', 'collection', 'lienCourt']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('type')->label('Contenu')->badge()
                    ->state(fn (Signalement $signalement): string => self::TYPES[$signalement->type()]),
                TextColumn::make('apercu')->label('Ce qui est signalé')->wrap()
                    ->state(fn (Signalement $signalement): string => app(Moderation::class)->apercu($signalement)),
                TextColumn::make('masque')->label('Visibilité')->badge()
                    ->state(fn (Signalement $signalement): string => app(Moderation::class)->estMasque($signalement) ? 'masqué' : 'visible')
                    ->color(fn (string $state): string => $state === 'masqué' ? 'danger' : 'gray'),
                TextColumn::make('motif')->label('Motif')->wrap(),
                TextColumn::make('user.email')->label('Par')->placeholder('un visiteur'),
                TextColumn::make('statut')->label('Statut')->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUTS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'en_attente' => 'warning',
                        'traite' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('traitePar.email')->label('Décidé par')->placeholder('—')
                    ->description(fn (Signalement $signalement): ?string => $signalement->traite_le?->format('d/m/Y H:i')),
            ])
            ->filters([
                SelectFilter::make('statut')->label('Statut')->options(self::STATUTS)->default('en_attente'),
                SelectFilter::make('type')->label('Contenu')->options(self::TYPES)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereNotNull(Signalement::TYPES[$data['value']])
                        : $query),
            ])
            ->recordActions([
                Action::make('masquer')
                    ->label('Masquer le contenu')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Le contenu ne sera plus montré qu\'à son auteur. Tous ses signalements en attente seront traités.')
                    ->visible(fn (Signalement $signalement): bool => $signalement->cible() !== null && ! app(Moderation::class)->estMasque($signalement))
                    ->action(function (Signalement $signalement): void {
                        app(Moderation::class)->masquer($signalement, self::admin());
                        Notification::make()->title('Contenu masqué')->success()->send();
                    }),
                Action::make('retablir')
                    ->label('Rétablir le contenu')
                    ->icon(Heroicon::OutlinedEye)
                    ->requiresConfirmation()
                    ->visible(fn (Signalement $signalement): bool => app(Moderation::class)->estMasque($signalement))
                    ->action(function (Signalement $signalement): void {
                        app(Moderation::class)->retablir($signalement, self::admin());
                        Notification::make()->title('Contenu rétabli')->success()->send();
                    }),
                Action::make('rejeter')
                    ->label('Rejeter')
                    ->icon(Heroicon::OutlinedXMark)
                    ->visible(fn (Signalement $signalement): bool => $signalement->statut === 'en_attente')
                    ->action(function (Signalement $signalement): void {
                        app(Moderation::class)->rejeter($signalement, self::admin());
                        Notification::make()->title('Signalement rejeté')->success()->send();
                    }),
            ]);
    }

    private static function admin(): User
    {
        /** @var User */
        return auth()->user();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSignalements::route('/'),
        ];
    }
}
