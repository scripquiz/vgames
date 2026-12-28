<?php

namespace App\Filament\Resources\QuizClashSessions\Tables;

use App\Enums\QuizClashStatus;
use App\Filament\Resources\QuizClashSessions\QuizClashSessionResource;
use App\Filament\Resources\QuizClashSessions\Schemas\QuizClashSessionForm;
use App\Models\QuizClashSession;
use App\Services\QuizClashLeaderboardManager;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class QuizClashSessionsTable
{
    private const HIDE_WARNING = 'Players will no longer see it on Home or the Quiz Clash page. All scores are kept, and you can restore it at any time.';

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('starts_at')->label('Starts (IST)')->dateTime('j M Y, g:i A', config('vgames.site_timezone'))->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('players_count')->counts('players')->label('Players'),
                TextColumn::make('questions_count')->counts('questions')->label('Questions'),
                TextColumn::make('leaderboard')
                    ->label('Leaderboard')
                    ->state(fn (QuizClashSession $record): ?string => match (true) {
                        $record->status !== QuizClashStatus::Finished => null,
                        $record->hidden_at !== null => 'Hidden',
                        default => 'Shown',
                    })
                    ->color(fn (string $state): string => $state === 'Hidden' ? 'warning' : 'gray')
                    ->placeholder('—')
                    ->badge(),
            ])
            ->filters([
                TernaryFilter::make('hidden_at')
                    ->label('Leaderboard')
                    ->placeholder('All')
                    ->trueLabel('Hidden')
                    ->falseLabel('Shown')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('status', QuizClashStatus::Finished)->whereNotNull('hidden_at'),
                        false: fn (Builder $query): Builder => $query->where('status', QuizClashStatus::Finished)->whereNull('hidden_at'),
                    ),
            ])
            ->defaultSort('starts_at', 'desc')
            ->recordActions([
                EditAction::make(),
                Action::make('duplicate')
                    ->label('Duplicate')
                    ->icon('heroicon-o-document-duplicate')
                    ->modalHeading('Duplicate game')
                    ->modalDescription('Copies the questions, music and settings. Only the title and start time change.')
                    ->modalSubmitActionLabel('Duplicate')
                    ->fillForm(fn (QuizClashSession $record): array => ['title' => $record->title.' (copy)'])
                    ->schema([
                        TextInput::make('title')->required()->maxLength(255),
                        DateTimePicker::make('starts_at')
                            ->label('Start time')
                            ->timezone(config('vgames.site_timezone'))
                            ->seconds(false)
                            ->required()
                            ->helperText(fn (QuizClashSession $record): string => 'The lobby opens 5 minutes earlier. The game takes about '
                                .QuizClashSessionForm::gameMinutes($record->question_seconds, $record->result_seconds, $record->questionCount()).' minutes.')
                            ->rule(fn (QuizClashSession $record): Closure => QuizClashSessionForm::noOverlap(null, $record->question_seconds, $record->result_seconds, $record->questionCount())),
                    ])
                    ->action(function (QuizClashSession $record, array $data) {
                        $copy = $record->duplicate($data['title'], $data['starts_at']);

                        Notification::make()->title('Game duplicated')->success()->send();

                        return redirect(QuizClashSessionResource::getUrl('edit', ['record' => $copy]));
                    }),
                Action::make('cancel')
                    ->label('Cancel game')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (QuizClashSession $record): bool => $record->status === QuizClashStatus::Scheduled)
                    ->action(fn (QuizClashSession $record) => $record->update(['status' => QuizClashStatus::Cancelled])),
                Action::make('hideFromLeaderboards')
                    ->label('Hide leaderboard')
                    ->icon('heroicon-o-eye-slash')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Hide this leaderboard?')
                    ->modalDescription(self::HIDE_WARNING)
                    ->visible(fn (QuizClashSession $record): bool => $record->status === QuizClashStatus::Finished
                        && $record->hidden_at === null
                        && self::allowed('hideFromLeaderboards'))
                    ->action(fn (QuizClashSession $record) => self::hide(self::only($record))),
                Action::make('restoreToLeaderboards')
                    ->label('Restore leaderboard')
                    ->icon('heroicon-o-eye')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Restore this leaderboard?')
                    ->modalDescription('Players will see it again with the same scores and ranks.')
                    ->visible(fn (QuizClashSession $record): bool => $record->status === QuizClashStatus::Finished
                        && $record->hidden_at !== null
                        && self::allowed('hideFromLeaderboards'))
                    ->action(fn (QuizClashSession $record) => self::restore(self::only($record))),
                Action::make('deleteResults')
                    ->label('Delete results')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Delete the results of this game?')
                    ->modalDescription(fn (QuizClashSession $record): string => self::deleteWarning(self::only($record)))
                    ->modalSubmitActionLabel('Delete results')
                    ->visible(fn (QuizClashSession $record): bool => $record->status === QuizClashStatus::Finished
                        && $record->players_count > 0
                        && self::allowed('deleteResults'))
                    ->action(fn (QuizClashSession $record) => self::deleteResults(self::only($record))),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkHide')
                        ->label('Hide leaderboards')
                        ->icon('heroicon-o-eye-slash')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Hide the selected leaderboards?')
                        ->modalDescription(self::HIDE_WARNING.' Games that have not finished are skipped.')
                        ->visible(fn (): bool => self::allowed('hideFromLeaderboards'))
                        ->action(fn (Collection $records) => self::hide(self::selected($records)))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkRestore')
                        ->label('Restore leaderboards')
                        ->icon('heroicon-o-eye')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Restore the selected leaderboards?')
                        ->modalDescription('Players will see them again with the same scores and ranks.')
                        ->visible(fn (): bool => self::allowed('hideFromLeaderboards'))
                        ->action(fn (Collection $records) => self::restore(self::selected($records)))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkDeleteResults')
                        ->label('Delete results')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Delete the results of the selected games?')
                        ->modalDescription(fn (Collection $records): string => self::deleteWarning(self::selected($records)))
                        ->modalSubmitActionLabel('Delete results')
                        ->visible(fn (): bool => self::allowed('deleteResults'))
                        ->action(fn (Collection $records) => self::deleteResults(self::selected($records)))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    private static function allowed(string $ability): bool
    {
        return (bool) auth()->user()?->can($ability, QuizClashSession::class);
    }

    /** @return Builder<QuizClashSession> */
    private static function only(QuizClashSession $record): Builder
    {
        return QuizClashSession::query()->whereKey($record->getKey());
    }

    /**
     * @param  Collection<int, QuizClashSession>  $records
     * @return Builder<QuizClashSession>
     */
    private static function selected(Collection $records): Builder
    {
        return QuizClashSession::query()->whereKey($records->modelKeys());
    }

    /** @param  Builder<QuizClashSession>  $sessions */
    private static function deleteWarning(Builder $sessions): string
    {
        $counts = app(QuizClashLeaderboardManager::class)->counts($sessions);

        return sprintf(
            'This permanently removes %s player entries, with their scores and answers, from %s finished game(s). The games and their questions stay. This cannot be undone.',
            number_format($counts['entries']),
            number_format($counts['games']),
        );
    }

    /** @param  Builder<QuizClashSession>  $sessions */
    private static function hide(Builder $sessions): void
    {
        $count = app(QuizClashLeaderboardManager::class)->hide($sessions);

        self::notify('Leaderboards hidden', "{$count} game(s) hidden from players.");
    }

    /** @param  Builder<QuizClashSession>  $sessions */
    private static function restore(Builder $sessions): void
    {
        $count = app(QuizClashLeaderboardManager::class)->restore($sessions);

        self::notify('Leaderboards restored', "{$count} game(s) shown to players again.");
    }

    /** @param  Builder<QuizClashSession>  $sessions */
    private static function deleteResults(Builder $sessions): void
    {
        $removed = app(QuizClashLeaderboardManager::class)->deleteResults($sessions);

        self::notify('Results deleted', "{$removed['entries']} player entries removed from {$removed['games']} game(s).");
    }

    private static function notify(string $title, string $body): void
    {
        Notification::make()->success()->title($title)->body($body)->send();
    }
}
