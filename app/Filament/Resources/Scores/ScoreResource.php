<?php

namespace App\Filament\Resources\Scores;

use App\Enums\GamePermission;
use App\Filament\Resources\Scores\Pages\ListScores;
use App\Filament\Support\GameScope;
use App\Models\Round;
use App\Models\Score;
use App\Services\RoundRanker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/** Score moderation: edit, flag, unflag or delete, then re-rank the round. */
class ScoreResource extends Resource
{
    protected static ?string $model = Score::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['round.game', 'user']);
        $ids = GameScope::ids(GamePermission::Entries);

        return $ids === null
            ? $query
            : $query->whereHas('round', fn (Builder $q) => $q->whereIn('game_id', $ids));
    }

    /** Re-rank a finalized round; for one still open, just drop its cached leaderboard. */
    public static function afterModeration(Round $round, string $message): void
    {
        static::rerank($round);

        Notification::make()->success()->title($message)->send();
    }

    private static function rerank(Round $round): void
    {
        if (! app(RoundRanker::class)->recalculate($round)) {
            Cache::forget($round->leaderboardCacheKey());
        }
    }

    /**
     * Change many scores one by one, so each is in the activity log, then
     * re-rank every affected round once.
     *
     * @param  Collection<int, Score>  $scores
     * @param  callable(Score): mixed  $change
     */
    private static function moderateMany(Collection $scores, callable $change, string $verb): void
    {
        DB::transaction(fn () => $scores->each(fn (Score $score) => $change($score)));

        Round::query()
            ->whereKey($scores->pluck('round_id')->unique()->values()->all())
            ->with('game')
            ->get()
            ->each(fn (Round $round) => static::rerank($round));

        Notification::make()->success()->title("{$scores->count()} scores {$verb}")->send();
    }

    /**
     * Rounds of one game the admin may moderate, newest first, labelled by start time.
     *
     * @return array<int, string>
     */
    public static function roundOptions(mixed $gameId, string $timezone): array
    {
        if (blank($gameId) || ! array_key_exists((int) $gameId, GameScope::options(GamePermission::Entries))) {
            return [];
        }

        return Round::query()
            ->where('game_id', $gameId)
            ->orderByDesc('starts_at')
            ->get(['id', 'starts_at'])
            ->mapWithKeys(fn (Round $round): array => [$round->id => $round->starts_at->timezone($timezone)->format('d M Y H:i')])
            ->all();
    }

    public static function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->columns([
                TextColumn::make('round.game.name')
                    ->label('Game'),
                TextColumn::make('round.starts_at')
                    ->label('Round')
                    ->dateTime('d M H:i', $tz),
                TextColumn::make('user.leaderboard_name')
                    ->label('Player')
                    ->searchable(),
                TextColumn::make('score')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('duration_ms')
                    ->label('Time')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : number_format($state / 1000, 1).' s')
                    ->sortable(),
                IconColumn::make('verified')
                    ->boolean(),
                IconColumn::make('flagged')
                    ->boolean()
                    ->trueColor('danger')
                    ->falseColor('gray'),
                TextColumn::make('flag_reason')
                    ->label('Reason')
                    ->limit(40)
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Submitted')
                    ->dateTime('d M H:i:s', $tz)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('game_round')
                    ->schema([
                        Select::make('game')
                            ->label('Game')
                            ->options(fn (): array => GameScope::options(GamePermission::Entries))
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('round', null)),
                        Select::make('round')
                            ->label('Round')
                            ->placeholder(fn (Get $get): string => filled($get('game')) ? 'All rounds' : 'Pick a game first')
                            ->disabled(fn (Get $get): bool => blank($get('game')))
                            ->options(fn (Get $get): array => static::roundOptions($get('game'), $tz)),
                    ])
                    ->columns(2)
                    ->query(function (Builder $query, array $data): Builder {
                        if (filled($data['game'] ?? null)) {
                            $query->whereHas('round', fn (Builder $round) => $round->where('game_id', $data['game']));
                        }

                        if (filled($data['round'] ?? null)) {
                            $query->where('round_id', $data['round']);
                        }

                        return $query;
                    })
                    ->indicateUsing(function (array $data) use ($tz): array {
                        $indicators = [];

                        if (filled($data['game'] ?? null)) {
                            $indicators[] = Indicator::make('Game: '.(GameScope::options(GamePermission::Entries)[$data['game']] ?? $data['game']))
                                ->removeField('game');
                        }

                        if (filled($data['round'] ?? null)) {
                            $indicators[] = Indicator::make('Round: '.(static::roundOptions($data['game'] ?? null, $tz)[$data['round']] ?? $data['round']))
                                ->removeField('round');
                        }

                        return $indicators;
                    }),
                TernaryFilter::make('flagged'),
                TernaryFilter::make('verified'),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('edit')
                        ->label('Edit score')
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->visible(fn (Score $record): bool => (bool) auth()->user()?->can('update', $record))
                        ->fillForm(fn (Score $record): array => [
                            'score' => $record->score,
                            'duration_ms' => $record->duration_ms,
                        ])
                        ->schema([
                            TextInput::make('score')->integer()->required(),
                            TextInput::make('duration_ms')->label('Duration (ms)')->integer()->minValue(0),
                        ])
                        ->action(function (Score $record, array $data): void {
                            $record->update([
                                'score' => (int) $data['score'],
                                'duration_ms' => filled($data['duration_ms']) ? (int) $data['duration_ms'] : null,
                            ]);
                            static::afterModeration($record->round, 'Score updated');
                        }),
                    Action::make('flag')
                        ->label('Flag')
                        ->icon(Heroicon::OutlinedFlag)
                        ->color('danger')
                        ->visible(fn (Score $record): bool => ! $record->flagged && (bool) auth()->user()?->can('flag', $record))
                        ->schema([
                            TextInput::make('flag_reason')->label('Reason')->required()->maxLength(255),
                        ])
                        ->action(function (Score $record, array $data): void {
                            $record->update(['flagged' => true, 'flag_reason' => $data['flag_reason']]);
                            static::afterModeration($record->round, 'Score flagged');
                        }),
                    Action::make('unflag')
                        ->label('Unflag')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (Score $record): bool => $record->flagged && (bool) auth()->user()?->can('flag', $record))
                        ->action(function (Score $record): void {
                            $record->update(['flagged' => false, 'flag_reason' => null]);
                            static::afterModeration($record->round, 'Score unflagged');
                        }),
                    Action::make('delete')
                        ->label('Delete')
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('The player keeps the attempt they used; the score is removed from the round.')
                        ->visible(fn (Score $record): bool => (bool) auth()->user()?->can('delete', $record))
                        ->action(function (Score $record): void {
                            $round = $record->round;
                            $record->delete();
                            static::afterModeration($round, 'Score deleted');
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkFlag')
                        ->label('Flag')
                        ->icon(Heroicon::OutlinedFlag)
                        ->color('danger')
                        ->visible(fn (): bool => (bool) auth()->user()?->can('moderateMany', Score::class))
                        ->schema([
                            TextInput::make('flag_reason')->label('Reason')->required()->maxLength(255),
                        ])
                        ->action(fn (Collection $records, array $data) => static::moderateMany(
                            $records->where('flagged', false),
                            fn (Score $score) => $score->update(['flagged' => true, 'flag_reason' => $data['flag_reason']]),
                            'flagged',
                        ))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkUnflag')
                        ->label('Unflag')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => (bool) auth()->user()?->can('moderateMany', Score::class))
                        ->action(fn (Collection $records) => static::moderateMany(
                            $records->where('flagged', true),
                            fn (Score $score) => $score->update(['flagged' => false, 'flag_reason' => null]),
                            'unflagged',
                        ))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkDelete')
                        ->label('Delete')
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Players keep the attempts they used; the scores are removed from their rounds. To let players play again, reset the round instead.')
                        ->visible(fn (): bool => (bool) auth()->user()?->can('moderateMany', Score::class))
                        ->action(fn (Collection $records) => static::moderateMany(
                            $records,
                            fn (Score $score) => $score->delete(),
                            'deleted',
                        ))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScores::route('/'),
        ];
    }
}
