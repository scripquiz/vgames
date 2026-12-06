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
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/** Score moderation: edit, flag, unflag or delete, then re-rank the round. */
class ScoreResource extends Resource
{
    protected static ?string $model = Score::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = 'Games';

    protected static ?int $navigationSort = 5;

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
        if (! app(RoundRanker::class)->recalculate($round)) {
            Cache::forget($round->leaderboardCacheKey());
        }

        Notification::make()->success()->title($message)->send();
    }

    public static function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->columns([
                TextColumn::make('round.game.name')
                    ->label('Game'),
                TextColumn::make('round.play_date')
                    ->label('Round')
                    ->date('d M Y')
                    ->sortable(),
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
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Submitted')
                    ->dateTime('d M H:i:s', $tz)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('game')
                    ->label('Game')
                    ->options(fn (): array => GameScope::options(GamePermission::Entries))
                    ->query(fn (Builder $q, array $data) => filled($data['value'] ?? null)
                        ? $q->whereHas('round', fn (Builder $r) => $r->where('game_id', $data['value']))
                        : $q),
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
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScores::route('/'),
        ];
    }
}
