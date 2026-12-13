<?php

namespace App\Filament\Resources\Rounds;

use App\Enums\GamePermission;
use App\Enums\RoundStatus;
use App\Filament\Resources\Rounds\Pages\ListRounds;
use App\Filament\Support\GameScope;
use App\Models\Quiz;
use App\Models\Round;
use App\Services\RoundDeleter;
use App\Services\RoundRanker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Read-only list of generated rounds, with finalize / recalculate for Entries admins. */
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
                TextColumn::make('scores_count')
                    ->label('Scores')
                    ->counts('scores'),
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
            ->defaultSort('starts_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRounds::route('/'),
        ];
    }
}
