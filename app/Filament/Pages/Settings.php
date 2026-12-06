<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Super-admin site settings: overall points awarded per round rank. */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $title = 'Site settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill([
            'rank_points' => implode(', ', Setting::rankPoints()),
            'rank_points_other' => Setting::rankPointsOther(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Overall points')
                    ->description('Points a player earns for their finishing rank in each finalized round. Changes apply the next time a round is finalized or recalculated.')
                    ->schema([
                        TextInput::make('rank_points')
                            ->label('Points for ranks 1, 2, 3, …')
                            ->helperText('Comma-separated, best rank first, e.g. 100, 80, 65')
                            ->required()
                            ->regex('/^\s*\d+(\s*,\s*\d+)*\s*$/'),
                        TextInput::make('rank_points_other')
                            ->label('Points for every rank after the list')
                            ->integer()
                            ->minValue(0)
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $points = array_map('intval', array_map('trim', explode(',', $data['rank_points'])));

        Setting::set('rank_points', array_values($points));
        Setting::set('rank_points_other', (int) $data['rank_points_other']);

        Notification::make()->success()->title('Settings saved')->send();
    }
}
