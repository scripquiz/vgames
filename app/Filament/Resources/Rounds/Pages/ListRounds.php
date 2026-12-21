<?php

namespace App\Filament\Resources\Rounds\Pages;

use App\Filament\Resources\Rounds\RoundResource;
use App\Models\Game;
use App\Models\Round;
use App\Services\LeaderboardManager;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListRounds extends ListRecords
{
    protected static string $resource = RoundResource::class;

    /** The rounds a whole-game or everything reset covers. */
    private static function roundsToReset(mixed $game, mixed $from, mixed $until): Builder
    {
        return Round::query()
            ->when($game !== 'all', fn (Builder $query) => $query->where('game_id', (int) $game))
            ->when($from, fn (Builder $query, string $date) => $query->whereDate('play_date', '>=', $date))
            ->when($until, fn (Builder $query, string $date) => $query->whereDate('play_date', '<=', $date));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetLeaderboards')
                ->label('Reset leaderboards')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->visible(fn (): bool => (bool) auth()->user()?->can('resetLeaderboard', Round::class))
                ->modalHeading('Reset leaderboards')
                ->modalDescription('Remove all player entries for one game or for every game. Leave the dates empty to cover all dates.')
                ->modalSubmitActionLabel('Reset')
                ->schema([
                    Select::make('game')
                        ->label('Game')
                        ->options(fn (): array => ['all' => 'All games']
                            + Game::query()->whereHas('rounds')->orderBy('name')->pluck('name', 'id')->all())
                        ->live()
                        ->required(),
                    DatePicker::make('from')->label('From date')->live(),
                    DatePicker::make('until')->label('To date')->live()->afterOrEqual('from'),
                    TextEntry::make('warning')
                        ->label('What will be removed')
                        ->state(fn (Get $get): string => blank($get('game'))
                            ? 'Pick a game to see what will be removed.'
                            : RoundResource::resetWarning(static::roundsToReset($get('game'), $get('from'), $get('until')))),
                    TextInput::make('confirm')
                        ->label('Type RESET to confirm')
                        ->required()
                        ->in(['RESET'])
                        ->validationMessages(['in' => 'Type RESET exactly.']),
                ])
                ->action(function (array $data): void {
                    abort_unless((bool) auth()->user()?->can('resetLeaderboard', Round::class), 403);

                    RoundResource::notifyReset(app(LeaderboardManager::class)->reset(
                        static::roundsToReset($data['game'], $data['from'] ?? null, $data['until'] ?? null),
                    ));
                }),
        ];
    }
}
