<?php

namespace App\Filament\Pages;

use App\Support\Babel\Reglages as ReglagesBibliotheque;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * A8 : les réglages de la bibliothèque. Le nom et la description sont publiés par GET /identite et
 * GET /app/infos ; fermer les inscriptions répond 403 ERR_REGISTRATION_CLOSED à toute inscription.
 *
 * @property-read Schema $form
 */
class Reglages extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Réglages';

    protected static ?string $title = 'Réglages de la bibliothèque';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(ReglagesBibliotheque::tous());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make('nom')->label('Nom')->required()->maxLength(100),
                Textarea::make('description')->label('Description')->maxLength(1000),
                TextInput::make('application_web')->label('Adresse de l\'application web')->url()->nullable()
                    ->helperText('Les autres bibliothèques peuvent proposer d\'y ouvrir une page. Vide : aucune.'),
                Toggle::make('inscriptions_ouvertes')->label('Inscriptions ouvertes'),
                TextInput::make('duree_lien_visiteur_jours')->label('Durée maximale d\'un lien court créé sans compte (jours)')
                    ->required()->integer()->minValue(1)->maxValue(365),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('enregistrer')
                ->footer([
                    Actions::make([
                        Action::make('enregistrer')->label('Enregistrer')->submit('enregistrer'),
                    ]),
                ]),
        ]);
    }

    public function enregistrer(): void
    {
        $donnees = $this->form->getState();
        $donnees['description'] = (string) ($donnees['description'] ?? '');
        $donnees['application_web'] = filled($donnees['application_web'] ?? null) ? $donnees['application_web'] : null;
        $donnees['inscriptions_ouvertes'] = (bool) ($donnees['inscriptions_ouvertes'] ?? false);
        $donnees['duree_lien_visiteur_jours'] = (int) $donnees['duree_lien_visiteur_jours'];

        ReglagesBibliotheque::enregistrer($donnees);

        Notification::make()->title('Réglages enregistrés')->success()->send();
    }
}
