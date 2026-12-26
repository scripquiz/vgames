<?php

namespace App\Filament\Resources\Rounds;

use App\Enums\GamePermission;
use App\Enums\Role;
use App\Enums\RoundStatus;
use App\Filament\Resources\Rounds\Pages\ListRounds;
use App\Filament\Support\GameScope;
use App\Games\Verifiers\WordleVerifier;
use App\Models\Quiz;
use App\Models\Round;
use App\Models\SlidePicture;
use App\Services\LeaderboardManager;
use App\Services\RoundDeleter;
use App\Services\RoundRanker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Read-only list of generated rounds, with finalize / recalculate for Entries
 * admins and leaderboard hide / restore / reset for Super Admins.
 */
class RoundResource extends Resource
{
    protected static ?string $model = Round::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return GameScope::apply(
            parent::getEloquentQuery()->with('game'),
            'game_id',
            GamePermission::Reports,
            GamePermission::Entries,
        );
    }

    /** What a reset removes, worded for its confirmation. */
    public static function resetWarning(Builder $rounds): string
    {
        $counts = app(LeaderboardManager::class)->counts($rounds);

        return sprintf(
            'This permanently deletes %s entries by %s players in %s rounds, and their overall points from those rounds. The rounds stay. In a round that is still live, players can play again. This cannot be undone.',
            number_format($counts['entries']),
            number_format($counts['players']),
            number_format($counts['rounds']),
        );
    }

    /** @param  array{rounds: int, entries: int, players: int}  $removed */
    public static function notifyReset(array $removed): void
    {
        Notification::make()->success()->title('Leaderboard reset')
            ->body("{$removed['entries']} entries by {$removed['players']} players removed from {$removed['rounds']} rounds.")
            ->send();
    }

    /** A Wordle round's answer, e.g. "AARON". */
    private static function wordleWord(Round $round): string
    {
        return app(WordleVerifier::class)->answerFor((string) $round->seed, $round->puzzle_id);
    }

    /** @param  Collection<int, Round>  $records */
    private static function selected(Collection $records): Builder
    {
        return Round::query()->whereKey($records->modelKeys());
    }

    public static function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->columns([
                TextColumn::make('game.name')
                    ->label('Game')
                    ->searchable(),
                TextColumn::make('play_date')
                    ->label('Date')
                    ->date('D, d M Y')
                    ->sortable(),
                TextColumn::make('starts_at')
                    ->label('Starts')
                    ->dateTime('d M H:i', $tz)
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->label('Ends')
                    ->dateTime('d M H:i', $tz),
                TextColumn::make('state')
                    ->label('Status')
                    ->state(fn (Round $record): RoundStatus => $record->state())
                    ->formatStateUsing(fn (RoundStatus $state): string => $state->label())
                    ->color(fn (RoundStatus $state): string => $state->color())
                    ->badge(),
                TextColumn::make('quiz')
                    ->label('Quiz')
                    ->state(fn (Round $record): ?string => $record->game?->slug === 'tamil-quiz'
                        ? Quiz::query()->whereKey($record->puzzle_id)->value('title')
                        : null)
                    ->placeholder('—'),
                TextColumn::make('picture')
                    ->label('Picture')
                    ->state(fn (Round $record): ?string => $record->game?->slug === 'slide-puzzle' && $record->puzzle_id !== null
                        ? SlidePicture::query()->whereKey($record->puzzle_id)->value('title')
                        : null)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('word')
                    ->label('Word')
                    ->state(fn (Round $record): ?string => $record->game?->slug === 'wordle' && auth()->user()?->can('viewWord', $record)
                        ? self::wordleWord($record)
                        : null)
                    ->placeholder('—')
                    ->visible(fn (): bool => (bool) auth()->user()?->hasRole(Role::SuperAdmin->value))
                    ->toggleable(),
                TextColumn::make('scores_count')
                    ->label('Scores')
                    ->counts('scores'),
                TextColumn::make('leaderboard')
                    ->label('Leaderboard')
                    ->state(fn (Round $record): string => $record->hidden_at === null ? 'Shown' : 'Hidden')
                    ->color(fn (string $state): string => $state === 'Hidden' ? 'warning' : 'gray')
                    ->badge(),
                TextColumn::make('finalized_at')
                    ->label('Finalized')
                    ->dateTime('d M H:i', $tz)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('game_id')
                    ->label('Game')
                    ->options(fn (): array => GameScope::options(GamePermission::Reports, GamePermission::Entries)),
                SelectFilter::make('state')
                    ->label('Status')
                    ->options(RoundStatus::options())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->inState(RoundStatus::from($data['value']))
                        : $query),
                Filter::make('play_date')
                    ->schema([
                        DatePicker::make('from')->label('From date'),
                        DatePicker::make('until')->label('To date'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('play_date', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('play_date', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_filter([
                        filled($data['from'] ?? null)
                            ? Indicator::make('From '.Carbon::parse($data['from'])->format('d M Y'))->removeField('from')
                            : null,
                        filled($data['until'] ?? null)
                            ? Indicator::make('To '.Carbon::parse($data['until'])->format('d M Y'))->removeField('until')
                            : null,
                    ])),
                TernaryFilter::make('hidden_at')
                    ->label('Leaderboard')
                    ->nullable()
                    ->placeholder('All')
                    ->trueLabel('Hidden')
                    ->falseLabel('Shown'),
            ])
            ->recordActions([
                Action::make('finalize')
                    ->label('Finalize')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Rank this round now and award overall points.')
                    ->visible(fn (Round $record): bool => $record->state() === RoundStatus::Ended
                        && (bool) auth()->user()?->can('finalize', $record))
                    ->action(function (Round $record): void {
                        app(RoundRanker::class)->finalize($record);
                        Notification::make()->success()->title('Round finalized')->send();
                    }),
                Action::make('recalculate')
                    ->label('Recalculate')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('Re-rank this round from its current scores and refresh overall points.')
                    ->visible(fn (Round $record): bool => $record->state() === RoundStatus::Finalized
                        && (bool) auth()->user()?->can('recalculate', $record))
                    ->action(function (Round $record): void {
                        app(RoundRanker::class)->recalculate($record);
                        Notification::make()->success()->title('Round recalculated')->send();
                    }),
                Action::make('setQuiz')
                    ->label('Set quiz')
                    ->icon(Heroicon::OutlinedPuzzlePiece)
                    ->color('gray')
                    ->modalDescription('Choose the quiz for this round. Only active quizzes with 10 questions are listed.')
                    ->fillForm(fn (Round $record): array => ['puzzle_id' => $record->puzzle_id])
                    ->schema([
                        Select::make('puzzle_id')
                            ->label('Quiz')
                            ->options(fn (): array => Quiz::query()->whereKey(Quiz::playableIds())->orderBy('title')->pluck('title', 'id')->all())
                            ->required(),
                    ])
                    ->visible(fn (Round $record): bool => $record->game?->slug === 'tamil-quiz'
                        && $record->starts_at->isFuture()
                        && ! $record->playSessions()->exists()
                        && (bool) auth()->user()?->can('setQuiz', $record))
                    ->action(function (Round $record, array $data): void {
                        $record->update(['puzzle_id' => (int) $data['puzzle_id']]);
                        Notification::make()->success()->title('Quiz set for this round')->send();
                    }),
                Action::make('setPicture')
                    ->label('Set picture')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->color('gray')
                    ->modalDescription('Choose the Slide Puzzle picture for this round. Only active pictures are listed.')
                    ->fillForm(fn (Round $record): array => ['puzzle_id' => $record->puzzle_id])
                    ->schema([
                        Select::make('puzzle_id')
                            ->label('Picture')
                            ->options(fn (): array => SlidePicture::query()->where('active', true)->orderBy('title')->pluck('title', 'id')->all())
                            ->required(),
                    ])
                    ->visible(fn (Round $record): bool => $record->game?->slug === 'slide-puzzle'
                        && $record->starts_at->isFuture()
                        && ! $record->playSessions()->exists()
                        && (bool) auth()->user()?->can('setPicture', $record))
                    ->action(function (Round $record, array $data): void {
                        $record->update(['puzzle_id' => (int) $data['puzzle_id']]);
                        Notification::make()->success()->title('Picture set for this round')->send();
                    }),
                Action::make('setWord')
                    ->label('Change word')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('gray')
                    ->modalDescription(fn (Round $record): string => 'Current word: '.self::wordleWord($record).'. Choose another word for this round.')
                    ->fillForm(fn (Round $record): array => ['puzzle_id' => $record->puzzle_id])
                    ->schema([
                        Select::make('puzzle_id')
                            ->label('Word')
                            ->options(fn (): array => app(WordleVerifier::class)->wordOptions())
                            ->searchable()
                            ->required(),
                    ])
                    ->visible(fn (Round $record): bool => $record->game?->slug === 'wordle'
                        && $record->starts_at->isFuture()
                        && ! $record->playSessions()->exists()
                        && (bool) auth()->user()?->can('setWord', $record))
                    ->action(function (Round $record, array $data): void {
                        $record->update(['puzzle_id' => (int) $data['puzzle_id']]);
                        Notification::make()->success()->title('Word changed for this round')->send();
                    }),
                Action::make('hideFromLeaderboards')
                    ->label('Hide')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Hide this round from leaderboards?')
                    ->modalDescription('Its scores are kept, but the round no longer counts on its board, past winners or overall points. You can restore it at any time.')
                    ->visible(fn (Round $record): bool => $record->hidden_at === null
                        && ! $record->starts_at->isFuture()
                        && (bool) auth()->user()?->can('hideFromLeaderboards', $record))
                    ->action(function (Round $record): void {
                        app(LeaderboardManager::class)->hide(Round::query()->whereKey($record->id));
                        Notification::make()->success()->title('Round hidden from leaderboards')->send();
                    }),
                Action::make('restoreToLeaderboards')
                    ->label('Restore')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Restore this round to leaderboards?')
                    ->modalDescription('The round is ranked again from its kept scores and its overall points come back.')
                    ->visible(fn (Round $record): bool => $record->hidden_at !== null
                        && (bool) auth()->user()?->can('hideFromLeaderboards', $record))
                    ->action(function (Round $record): void {
                        app(LeaderboardManager::class)->restore(Round::query()->whereKey($record->id));
                        Notification::make()->success()->title('Round restored to leaderboards')->send();
                    }),
                Action::make('resetLeaderboard')
                    ->label('Reset')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Reset this leaderboard?')
                    ->modalDescription(fn (Round $record): string => static::resetWarning(Round::query()->whereKey($record->id)))
                    ->visible(fn (Round $record): bool => ! $record->starts_at->isFuture()
                        && (bool) auth()->user()?->can('resetLeaderboard', $record))
                    ->action(function (Round $record): void {
                        static::notifyReset(app(LeaderboardManager::class)->reset(Round::query()->whereKey($record->id)));
                    }),
                Action::make('deleteRound')
                    ->label('Delete round')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Delete this round?')
                    ->modalDescription('This permanently deletes the round with all its play sessions, scores and results. The game stays. If an active schedule entry still covers this date, the round will be generated again: deactivate or edit that entry too.')
                    ->visible(fn (Round $record): bool => (bool) auth()->user()?->can('deleteWithData', $record))
                    ->action(function (Round $record): void {
                        $removed = app(RoundDeleter::class)->delete($record);
                        Notification::make()->success()->title('Round deleted')
                            ->body("{$removed['scores']} scores removed.")->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkHide')
                        ->label('Hide from leaderboards')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('Scores are kept, but these rounds no longer count on their boards, past winners or overall points. Rounds that have not started are skipped.')
                        ->visible(fn (): bool => (bool) auth()->user()?->can('hideFromLeaderboards', Round::class))
                        ->action(function (Collection $records): void {
                            $hidden = app(LeaderboardManager::class)->hide(static::selected($records));
                            Notification::make()->success()->title("{$hidden} rounds hidden from leaderboards")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkRestore')
                        ->label('Restore to leaderboards')
                        ->icon(Heroicon::OutlinedEye)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Hidden rounds are ranked again from their kept scores and their overall points come back.')
                        ->visible(fn (): bool => (bool) auth()->user()?->can('hideFromLeaderboards', Round::class))
                        ->action(function (Collection $records): void {
                            $restored = app(LeaderboardManager::class)->restore(static::selected($records));
                            Notification::make()->success()->title("{$restored} rounds restored to leaderboards")->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkReset')
                        ->label('Reset leaderboards')
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Reset the selected leaderboards?')
                        ->modalDescription(fn (Collection $records): string => static::resetWarning(static::selected($records)))
                        ->visible(fn (): bool => (bool) auth()->user()?->can('resetLeaderboard', Round::class))
                        ->action(function (Collection $records): void {
                            static::notifyReset(app(LeaderboardManager::class)->reset(static::selected($records)));
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('starts_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRounds::route('/'),
        ];
    }
}
