<?php

namespace App\Filament\Resources\Reseau\Pages;

use App\Filament\Resources\Reseau\BibliothequeResource;
use App\Filament\Widgets\EtatDuReseau;
use App\Services\Babel\Annuaire;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

class ManageReseau extends ManageRecords
{
    protected static string $resource = BibliothequeResource::class;

    protected function getHeaderWidgets(): array
    {
        return [EtatDuReseau::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Relire la liste des pairs (GET /pairs), sans s'annoncer
            Action::make('relire')
                ->label('Relire l\'annuaire')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function (Annuaire $annuaire): void {
                    try {
                        $pairs = $annuaire->relire();
                    } catch (RuntimeException $e) {
                        Notification::make()->title('Annuaire injoignable')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $enLigne = count(array_filter($pairs, fn (array $pair): bool => ($pair['en_ligne'] ?? false) === true));
                    Notification::make()->title('Annuaire relu')->body(count($pairs)." bibliothèque(s), dont {$enLigne} en ligne.")->success()->send();
                }),
            Action::make('annuaire')
                ->label('Ouvrir l\'annuaire')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => rtrim((string) config('bibliotheque.annuaire'), '/'), shouldOpenInNewTab: true)
                ->visible(fn (): bool => filled(config('bibliotheque.annuaire'))),
        ];
    }
}
