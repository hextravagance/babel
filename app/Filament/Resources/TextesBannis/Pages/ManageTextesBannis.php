<?php

namespace App\Filament\Resources\TextesBannis\Pages;

use App\Filament\Resources\TextesBannis\TexteBanniResource;
use App\Models\TexteBanni;
use App\Services\Babel\Normalisateur;
use App\Services\Babel\ReleveTextesBannis;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

class ManageTextesBannis extends ManageRecords
{
    protected static string $resource = TexteBanniResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // A6 : bannir un texte chez nous ; il est appliqué tout de suite et publié au réseau
            CreateAction::make()
                ->label('Bannir un texte')
                ->using(fn (array $data): TexteBanni => TexteBanni::bannir(
                    Normalisateur::normaliser((string) $data['texte']),
                    filled($data['motif'] ?? null) ? (string) $data['motif'] : null,
                )),

            // A7 : relever les textes bannis par les pairs en ligne (jeton réseau)
            Action::make('relever')
                ->label('Relever chez les pairs')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(function (ReleveTextesBannis $releve): void {
                    try {
                        $bilan = $releve->relever();
                    } catch (RuntimeException $e) {
                        Notification::make()->title('Relève impossible')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $corps = "{$bilan['nouveaux']} nouveau(x) texte(s) proposé(s), relevé(s) chez {$bilan['pairs']} pair(s).";
                    if ($bilan['injoignables'] !== []) {
                        $corps .= ' Injoignables : '.implode(', ', $bilan['injoignables']).'.';
                    }
                    Notification::make()->title('Relève terminée')->body($corps)->success()->send();
                }),
        ];
    }
}
