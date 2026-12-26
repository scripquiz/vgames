<?php

namespace App\Filament\Resources\ScheduleEntries;

use App\Enums\GamePermission;
use App\Filament\Resources\ScheduleEntries\Pages\CreateScheduleEntry;
use App\Filament\Resources\ScheduleEntries\Pages\EditScheduleEntry;
use App\Filament\Resources\ScheduleEntries\Pages\ListScheduleEntries;
use App\Filament\Support\GameScope;
use App\Models\Game;
use App\Models\ScheduleEntry;
use App\Models\SlidePicture;
use App\Services\RoundScheduler;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use UnitEnum;

/** Which games run when: once-only rounds, and daily, weekly or monthly games. */
class ScheduleEntryResource extends Resource
{
    protected static ?string $model = ScheduleEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Schedule';

    protected static ?string $modelLabel = 'schedule entry';

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return GameScope::apply(parent::getEloquentQuery(), 'game_id', GamePermission::Schedule);
    }

    public static function form(Schema $schema): Schema
    {
        $isSpecial = fn (Get $get): bool => $get('cadence') === ScheduleEntry::SPECIAL;
        $isRepeating = fn (Get $get): bool => $get('cadence') !== ScheduleEntry::SPECIAL && (bool) $get('recurring');

        return $schema
            ->columns(2)
            ->components([
                Select::make('cadence')
                    ->options(ScheduleEntry::CADENCES)
                    ->default(ScheduleEntry::SPECIAL)
                    ->live()
                    ->required(),
                Select::make('game_id')
                    ->label('Game')
                    ->options(fn (): array => GameScope::options(GamePermission::Schedule))
                    ->rule(fn (): In => Rule::in(array_keys(GameScope::options(GamePermission::Schedule))))
                    ->required(fn (Get $get): bool => ! $isSpecial($get))
                    ->live()
                    ->helperText(fn (Get $get): ?string => $isSpecial($get) ? 'Leave empty for "no game" on that date.' : null),
                Select::make('slide_picture_id')
                    ->label('Picture')
                    ->options(fn (): array => SlidePicture::query()->where('active', true)->orderBy('title')->pluck('title', 'id')->all())
                    ->helperText('Leave empty to rotate pictures automatically.')
                    ->visible(fn (Get $get): bool => filled($get('game_id'))
                        && Game::query()->whereKey($get('game_id'))->value('slug') === 'slide-puzzle'),
                DatePicker::make('start_date')
                    ->label(fn (Get $get): string => $isSpecial($get) ? 'Date' : 'Starts on')
                    ->default(now(config('vgames.site_timezone'))->toDateString())
                    ->required(),
                TextInput::make('start_time')
                    ->label('Starts at (HH:MM, site time)')
                    ->default(config('vgames.round_start'))
                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                    ->required(),
                TextInput::make('duration_minutes')
                    ->label('Duration (minutes)')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(10080)
                    ->default(1440)
                    ->required(),
                TextInput::make('priority')
                    ->integer()
                    ->default(0)
                    ->helperText('Higher shows first when several games run on one day.'),
                Select::make('weekdays')
                    ->options(ScheduleEntry::WEEKDAYS)
                    ->multiple()
                    ->visible(fn (Get $get): bool => $get('cadence') === ScheduleEntry::WEEKLY)
                    ->helperText('Empty means the weekday of the start date.'),
                Select::make('month_mode')
                    ->label('Monthly on')
                    ->options(['day' => 'A day of the month', 'nth' => 'A weekday, e.g. second Friday'])
                    ->default('day')
                    ->live()
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Select $component, ?ScheduleEntry $record) => $component->state($record?->month_nth !== null ? 'nth' : 'day'))
                    ->visible(fn (Get $get): bool => $get('cadence') === ScheduleEntry::MONTHLY),
                TextInput::make('month_day')
                    ->label('Day of month')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(31)
                    ->visible(fn (Get $get): bool => $get('cadence') === ScheduleEntry::MONTHLY && $get('month_mode') !== 'nth')
                    ->helperText('Months with fewer days use their last day.'),
                Select::make('month_nth')
                    ->label('Which one')
                    ->options(ScheduleEntry::NTH)
                    ->required(fn (Get $get): bool => $get('cadence') === ScheduleEntry::MONTHLY && $get('month_mode') === 'nth')
                    ->visible(fn (Get $get): bool => $get('cadence') === ScheduleEntry::MONTHLY && $get('month_mode') === 'nth'),
                Select::make('month_weekday')
                    ->label('Weekday')
                    ->options(ScheduleEntry::WEEKDAYS)
                    ->required(fn (Get $get): bool => $get('cadence') === ScheduleEntry::MONTHLY && $get('month_mode') === 'nth')
                    ->visible(fn (Get $get): bool => $get('cadence') === ScheduleEntry::MONTHLY && $get('month_mode') === 'nth'),
                Toggle::make('recurring')
                    ->default(true)
                    ->live()
                    ->visible(fn (Get $get): bool => ! $isSpecial($get)),
                TextInput::make('occurrences')
                    ->label('Number of times')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(3650)
                    ->visible($isRepeating)
                    ->helperText('Leave blank to repeat forever.'),
                DatePicker::make('end_date')
                    ->label('Ends on (optional)')
                    ->afterOrEqual('start_date')
                    ->visible($isRepeating),
                Toggle::make('active')
                    ->default(true),
                Textarea::make('note')
                    ->rows(2)
                    ->maxLength(500)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('game.name')
                    ->label('Game')
                    ->placeholder('No game'),
                TextColumn::make('cadence')
                    ->formatStateUsing(fn (ScheduleEntry $record): string => $record->summary()),
                TextColumn::make('start_time')
                    ->label('Starts')
                    ->description(fn (ScheduleEntry $record): string => $record->duration_minutes.' min'),
                TextColumn::make('next_dates')
                    ->label('Next dates')
                    ->state(function (ScheduleEntry $record): string {
                        $today = CarbonImmutable::parse(now(config('vgames.site_timezone'))->toDateString());

                        return collect($record->nextDates($today, 3))->map(fn (CarbonImmutable $d): string => $d->format('D j M'))->implode(', ') ?: 'None';
                    }),
                IconColumn::make('active')
                    ->boolean(),
            ])
            ->filters([
                Filter::make('active_games')
                    ->label('Active games only')
                    ->toggle()
                    ->default()
                    ->query(fn (Builder $query): Builder => $query->running()),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->after(fn () => app(RoundScheduler::class)->generate()),
            ])
            ->defaultSort('start_date', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleEntries::route('/'),
            'create' => CreateScheduleEntry::route('/create'),
            'edit' => EditScheduleEntry::route('/{record}/edit'),
        ];
    }
}
