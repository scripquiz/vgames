<?php

namespace App\Filament\Resources\QuizClashSessions\RelationManagers;

use App\Enums\QuizClashStatus;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Services\QuizClashLeaderboardManager;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The players of one game, with a Super Admin control to remove a single entry. */
class PlayersRelationManager extends RelationManager
{
    protected static string $relationship = 'players';

    protected static ?string $title = 'Players';

    public function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user:id,leaderboard_name')->withCount('leaves'))
            ->columns([
                TextColumn::make('rank')->placeholder('-')->sortable(),
                TextColumn::make('user.leaderboard_name')->label('Player')->placeholder('Player')->searchable(),
                TextColumn::make('score')->numeric()->sortable(),
                TextColumn::make('total_ms')
                    ->label('Time')
                    ->formatStateUsing(fn (?int $state): string => number_format(($state ?? 0) / 1000, 1).'s')
                    ->sortable(),
                TextColumn::make('leaves_count')->label('Left')->numeric()->sortable(),
                TextColumn::make('joined_at')->label('Joined')->dateTime('d M H:i', $tz)->placeholder('-'),
            ])
            ->defaultSort(fn ($query) => $query->orderByDesc('score')->orderBy('total_ms')->orderBy('joined_at')->orderBy('id'))
            ->recordActions([
                Action::make('removeEntry')
                    ->label('Remove entry')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => $this->canRemoveEntries())
                    ->requiresConfirmation()
                    ->modalHeading('Remove this entry?')
                    ->modalDescription(fn (QuizClashPlayer $record): string => 'This permanently removes '
                        .($record->user?->leaderboard_name ?? 'Player')
                        ."'s score and answers from this game. The other players are re-ranked. This cannot be undone.")
                    ->modalSubmitActionLabel('Remove entry')
                    ->action(function (QuizClashPlayer $record): void {
                        $name = $record->user?->leaderboard_name ?? 'Player';

                        if (! app(QuizClashLeaderboardManager::class)->removeEntry($record)) {
                            Notification::make()->danger()->title('Only finished games can have entries removed')->send();

                            return;
                        }

                        Notification::make()->success()->title('Entry removed')->body("{$name} was removed and the leaderboard re-ranked.")->send();
                    }),
            ]);
    }

    /** Super Admins only, and only once the game is over. */
    private function canRemoveEntries(): bool
    {
        return $this->getOwnerRecord()->status === QuizClashStatus::Finished
            && (bool) auth()->user()?->can('deleteResults', QuizClashSession::class);
    }
}
