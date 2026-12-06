<?php

namespace App\Filament\Resources\ScheduleOverrides;

use App\Enums\GamePermission;
use App\Filament\Resources\ScheduleOverrides\Pages\CreateScheduleOverride;
use App\Filament\Resources\ScheduleOverrides\Pages\EditScheduleOverride;
use App\Filament\Resources\ScheduleOverrides\Pages\ListScheduleOverrides;
use App\Filament\Support\GameScope;
use App\Models\ScheduleOverride;
use App\Models\User;
use App\Services\RoundScheduler;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use UnitEnum;

/** One-off changes for a single date: a different game, a different time, or no game at all. */
class ScheduleOverrideResource extends Resource
{
    protected static ?string $model = ScheduleOverride::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Games';

    protected static ?string $navigationLabel = 'Date overrides';

    protected static ?string $modelLabel = 'date override';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        $ids = GameScope::ids(GamePermission::Schedule);
        $query = parent::getEloquentQuery();

        // "No game" days affect every game, so only super admins (ids === null) see them.
        return $ids === null ? $query : $query->whereIn('game_id', $ids);
    }

    private static function isSuperAdmin(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isSuperAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                DatePicker::make('date')
                    ->label('Date (site time)')
                    ->native(false)
                    ->displayFormat('D, d M Y')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'This date already has an override.']),
                Select::make('game_id')
                    ->label('Game')
                    ->options(fn (): array => GameScope::options(GamePermission::Schedule))
                    ->rule(fn (): \Illuminate\Validation\Rules\In => Rule::in(array_keys(GameScope::options(GamePermission::Schedule))))
                    ->placeholder('No game this day')
                    ->required(fn (): bool => ! static::isSuperAdmin())
                    ->helperText(fn (): ?string => static::isSuperAdmin() ? 'Leave empty for a day with no game.' : null),
                TextInput::make('start_time')
                    ->label('Starts at (HH:MM, site time)')
                    ->placeholder(config('vgames.round_start'))
                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                    ->helperText('Empty = the usual start time.'),
                TextInput::make('duration_minutes')
                    ->label('Duration (minutes)')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(10080)
                    ->placeholder('1440')
                    ->helperText('Empty = a full day.'),
                TextInput::make('note')
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')
                    ->date('D, d M Y')
                    ->sortable(),
                TextColumn::make('game.name')
                    ->label('Game')
                    ->placeholder('No game'),
                TextColumn::make('start_time')
                    ->label('Starts')
                    ->placeholder('Default'),
                TextColumn::make('duration_minutes')
                    ->label('Duration')
                    ->suffix(' min')
                    ->placeholder('Default'),
                TextColumn::make('note')
                    ->limit(40)
                    ->toggleable(),
            ])
            ->filters([
                TernaryFilter::make('upcoming')
                    ->label('Upcoming only')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $q) => $q->whereDate('date', '>=', now(config('vgames.site_timezone'))->toDateString()),
                        false: fn (Builder $q) => $q->whereDate('date', '<', now(config('vgames.site_timezone'))->toDateString()),
                    ),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->after(fn () => app(RoundScheduler::class)->generate()),
            ])
            ->defaultSort('date');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleOverrides::route('/'),
            'create' => CreateScheduleOverride::route('/create'),
            'edit' => EditScheduleOverride::route('/{record}/edit'),
        ];
    }
}
