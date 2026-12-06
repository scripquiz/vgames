<?php

namespace App\Filament\Resources\ScheduleSlots;

use App\Enums\GamePermission;
use App\Filament\Resources\ScheduleSlots\Pages\CreateScheduleSlot;
use App\Filament\Resources\ScheduleSlots\Pages\EditScheduleSlot;
use App\Filament\Resources\ScheduleSlots\Pages\ListScheduleSlots;
use App\Filament\Support\GameScope;
use App\Models\ScheduleSlot;
use App\Services\RoundScheduler;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use UnitEnum;

/** Which game runs on each weekday (site timezone), and when. */
class ScheduleSlotResource extends Resource
{
    protected static ?string $model = ScheduleSlot::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Games';

    protected static ?string $navigationLabel = 'Weekly schedule';

    protected static ?string $modelLabel = 'weekday slot';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return GameScope::apply(parent::getEloquentQuery(), 'game_id', GamePermission::Schedule);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('weekday')
                    ->options(ScheduleSlot::WEEKDAYS)
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'This weekday already has a game.']),
                Select::make('game_id')
                    ->label('Game')
                    ->options(fn (): array => GameScope::options(GamePermission::Schedule))
                    ->rule(fn (): \Illuminate\Validation\Rules\In => Rule::in(array_keys(GameScope::options(GamePermission::Schedule))))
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
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('weekday')
                    ->formatStateUsing(fn (int $state): string => ScheduleSlot::WEEKDAYS[$state] ?? (string) $state)
                    ->sortable(),
                TextColumn::make('game.name')
                    ->label('Game'),
                TextColumn::make('start_time')
                    ->label('Starts'),
                TextColumn::make('duration_minutes')
                    ->label('Duration')
                    ->suffix(' min'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->after(fn () => app(RoundScheduler::class)->generate()),
            ])
            ->defaultSort('weekday')
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleSlots::route('/'),
            'create' => CreateScheduleSlot::route('/create'),
            'edit' => EditScheduleSlot::route('/{record}/edit'),
        ];
    }
}
