<?php

namespace App\Filament\Resources\TextesBannis;

use App\Filament\Resources\TextesBannis\Pages\ManageTextesBannis;
use App\Models\TexteBanni;
use App\Services\Babel\Normalisateur;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * A6, A7 : les textes bannis. Les nôtres (bannis ici, publiés au réseau quand ils sont appliqués) et
 * ceux relevés chez les pairs (proposés, jamais republiés). Une page qui contient un texte banni
 * appliqué n'est plus montrée dans les collections, les pages populaires ni par un lien court.
 */
class TexteBanniResource extends Resource
{
    protected static ?string $model = TexteBanni::class;

    protected static ?string $modelLabel = 'texte banni';

    protected static ?string $pluralModelLabel = 'textes bannis';

    protected static ?string $navigationLabel = 'Textes bannis';

    protected static ?string $slug = 'textes-bannis';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static ?int $navigationSort = 3;

    private const STATUTS = ['propose' => 'Proposé', 'applique' => 'Appliqué', 'rejete' => 'Levé'];

    private const ORIGINES = ['local' => 'Chez nous', 'pair' => 'Relevé chez un pair'];

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('texte')
                    ->label('Texte à bannir')
                    ->helperText('Il est normalisé (F3) avant d\'être banni : minuscules, sans accents, une seule espace.')
                    ->required()
                    ->maxLength(3200)
                    ->rules([
                        fn (): Closure => function (string $attribut, mixed $valeur, Closure $echec): void {
                            $normalise = Normalisateur::normaliser((string) $valeur);
                            if ($normalise === '') {
                                $echec('Une fois normalisé, ce texte est vide.');
                            } elseif (TexteBanni::query()->where('empreinte', hash('sha256', $normalise))->exists()) {
                                $echec('Ce texte est déjà dans la liste.');
                            }
                        },
                    ])
                    ->columnSpanFull(),
                Textarea::make('motif')
                    ->label('Motif')
                    ->helperText('Publié avec le texte : il aide les autres bibliothèques à décider.')
                    ->maxLength(500)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('banni_le', 'desc')
            ->columns([
                TextColumn::make('texte')->label('Texte')->limit(80)->wrap()->searchable(),
                TextColumn::make('origine')->label('Origine')->badge()
                    ->formatStateUsing(fn (string $state): string => self::ORIGINES[$state] ?? $state),
                TextColumn::make('statut')->label('Statut')->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUTS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'applique' => 'danger',
                        'propose' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('motif')->label('Motif')->wrap()->placeholder('—'),
                TextColumn::make('banni_le')->label('Le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('statut')->label('Statut')->options(self::STATUTS),
                SelectFilter::make('origine')->label('Origine')->options(self::ORIGINES),
            ])
            ->recordActions([
                Action::make('appliquer')
                    ->label('Appliquer')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Les pages qui contiennent ce texte ne seront plus montrées chez nous.')
                    ->visible(fn (TexteBanni $texte): bool => $texte->statut !== 'applique')
                    ->action(function (TexteBanni $texte): void {
                        $texte->forceFill(['statut' => 'applique'])->save();
                        Notification::make()->title('Texte banni appliqué')->success()->send();
                    }),
                Action::make('lever')
                    ->label('Lever')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->requiresConfirmation()
                    ->modalDescription('Le texte n\'est plus appliqué ; s\'il est à nous, il disparaît de la liste publiée au réseau.')
                    ->visible(fn (TexteBanni $texte): bool => $texte->statut === 'applique')
                    ->action(function (TexteBanni $texte): void {
                        $texte->forceFill(['statut' => 'rejete'])->save();
                        Notification::make()->title('Bannissement levé')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTextesBannis::route('/'),
        ];
    }
}
