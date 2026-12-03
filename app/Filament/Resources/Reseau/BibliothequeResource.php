<?php

namespace App\Filament\Resources\Reseau;

use App\Filament\Resources\Reseau\Pages\ManageReseau;
use App\Models\Bibliotheque;
use App\Services\Babel\EtatReseau;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * A9 : l'état du réseau. Les bibliothèques que l'annuaire nous a données (et celles connues seulement
 * par une adresse importée, sans URL), leur état, leurs échecs de suite, le dernier contact et
 * l'empreinte de leur clé. Notre propre ligne n'y figure pas. Lecture seule : l'annuaire fait foi.
 */
class BibliothequeResource extends Resource
{
    protected static ?string $model = Bibliotheque::class;

    protected static ?string $modelLabel = 'bibliothèque';

    protected static ?string $pluralModelLabel = 'bibliothèques du réseau';

    protected static ?string $navigationLabel = 'Réseau';

    protected static ?string $slug = 'reseau';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 4;

    public const ETATS = ['en_ligne' => 'En ligne', 'hors_ligne' => 'Hors ligne', 'inconnu' => 'Inconnu'];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        // Le scope pairs() de Bibliotheque, écrit ici en clair : la ressource ne connaît que Builder<Model>.
        return parent::getEloquentQuery()->where('est_locale', false)->withCount('adresses');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nom')
            ->columns([
                TextColumn::make('nom')->label('Bibliothèque')
                    ->description(fn (Bibliotheque $pair): string => $pair->identifiant)
                    ->searchable(['nom', 'identifiant'])->sortable(),
                TextColumn::make('etat')->label('État')->badge()->sortable()
                    ->formatStateUsing(fn (string $state): string => self::ETATS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'en_ligne' => 'success',
                        'hors_ligne' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('echecs')->label('Échecs de suite')->numeric()->sortable()
                    ->color(fn (int $state): ?string => $state > 0 ? 'warning' : null),
                TextColumn::make('dernier_contact_le')->label('Dernier contact')->since()
                    ->dateTimeTooltip('d/m/Y H:i:s')->placeholder('jamais')->sortable(),
                TextColumn::make('url')->label('Adresse')->placeholder('inconnue (pas dans l\'annuaire)')
                    ->url(fn (Bibliotheque $pair): ?string => $pair->url ? $pair->url.'/api/v1/identite' : null, shouldOpenInNewTab: true)
                    ->limit(40)->toggleable(),
                TextColumn::make('empreinte_cle')->label('Empreinte de la clé')
                    ->formatStateUsing(fn (?string $state): string => $state ? substr($state, 0, 12).'…' : '—')
                    ->tooltip(fn (Bibliotheque $pair): ?string => $pair->empreinte_cle)
                    ->copyable()->fontFamily('mono')->placeholder('—')->toggleable(),
                TextColumn::make('cle_changee_le')->label('Clé changée')->badge()->color('danger')
                    ->dateTime('d/m/Y H:i')->placeholder('non')->sortable(),
                TextColumn::make('adresses_count')->label('Adresses retenues')->numeric()->sortable()
                    ->tooltip('Adresses de cette bibliothèque enregistrées ici (marque-pages, collections, annotations, liens courts)'),
            ])
            ->filters([
                SelectFilter::make('etat')->label('État')->options(self::ETATS),
                TernaryFilter::make('cle_changee_le')->label('Clé changée')->nullable(),
            ])
            ->recordActions([
                Action::make('sonder')
                    ->label('Sonder')
                    ->icon(Heroicon::OutlinedSignal)
                    ->visible(fn (Bibliotheque $pair): bool => filled($pair->url))
                    ->action(function (Bibliotheque $pair, EtatReseau $reseau): void {
                        $resultat = $reseau->sonder($pair);
                        Notification::make()
                            ->title($resultat['joignable'] ? "{$pair->nom} répond" : "{$pair->nom} ne répond pas")
                            ->body($resultat['message'])
                            ->status($resultat['joignable'] ? 'success' : 'danger')
                            ->send();
                    }),
            ])
            ->emptyStateHeading('Aucune bibliothèque connue')
            ->emptyStateDescription('Relisez l\'annuaire (php artisan babel:annoncer, ou le bouton ci-dessus).');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReseau::route('/'),
        ];
    }
}
