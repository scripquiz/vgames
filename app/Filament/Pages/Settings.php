<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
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

/** Super-admin site settings: overall points per round rank and the Rules page text. */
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
            'rules' => (string) Setting::get('rules', ''),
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
                Section::make('Rules page')
                    ->description('Text shown on the public Rules page.')
                    ->schema([
                        Textarea::make('rules')
                            ->label('Rules text')
                            ->helperText('Separate paragraphs with a blank line. Leave empty to show the default rules.')
                            ->rows(12)
                            ->maxLength(20000),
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

        $new = [
            'rank_points' => array_values(array_map('intval', array_map('trim', explode(',', $data['rank_points'])))),
            'rank_points_other' => (int) $data['rank_points_other'],
            'rules' => trim((string) ($data['rules'] ?? '')),
        ];
        $old = [
            'rank_points' => Setting::rankPoints(),
            'rank_points_other' => Setting::rankPointsOther(),
            'rules' => trim((string) Setting::get('rules', '')),
        ];

        foreach ($new as $key => $value) {
            Setting::set($key, $value);
        }

        $changed = array_keys(array_filter($new, fn ($value, $key) => $value !== $old[$key], ARRAY_FILTER_USE_BOTH));

        if ($changed !== []) {
            activity('settings')
                ->causedBy(auth()->user())
                ->withProperties([
                    'old' => array_intersect_key($old, array_flip($changed)),
                    'attributes' => array_intersect_key($new, array_flip($changed)),
                ])
                ->log('Updated site settings');
        }

        Notification::make()->success()->title('Settings saved')->send();
    }
}
