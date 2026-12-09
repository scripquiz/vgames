<?php

namespace App\Filament\Resources\Games\Pages;

use App\Filament\Resources\Games\GameResource;
use App\Services\GameDeleter;
use App\Services\RoundScheduler;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\HtmlString;

class EditGame extends EditRecord
{
    protected static string $resource = GameResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('removeGame')
                ->label('Delete game')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => auth()->user()->can('delete', $this->record))
                ->modalHeading(fn (): string => "Delete {$this->record->name}")
                ->modalDescription(function (): HtmlString {
                    $c = app(GameDeleter::class)->counts($this->record);
                    $live = $c['live'] > 0 ? ' <strong>A round is live right now.</strong>' : '';

                    return new HtmlString("{$c['rounds']} rounds ({$c['upcoming']} upcoming, {$c['past']} past), {$c['scores']} scores from {$c['players']} players.{$live}");
                })
                ->schema([
                    Radio::make('option')
                        ->label('What should happen?')
                        ->options([
                            GameDeleter::KEEP_HISTORY => 'Keep history: retire the game, remove unplayed upcoming rounds; past rounds and scores stay',
                            GameDeleter::UPCOMING_ONLY => 'Delete upcoming only: remove unplayed future rounds; the game stays active',
                            GameDeleter::EVERYTHING => 'Delete everything: rounds, scores, results and schedule; cannot be undone',
                        ])
                        ->default(GameDeleter::KEEP_HISTORY)
                        ->required()
                        ->live(),
                    TextInput::make('confirm_name')
                        ->label(fn (): string => "Type \"{$this->record->name}\" to confirm")
                        ->visible(fn ($get): bool => $get('option') === GameDeleter::EVERYTHING)
                        ->required(fn ($get): bool => $get('option') === GameDeleter::EVERYTHING)
                        ->in(fn (): array => [$this->record->name])
                        ->validationMessages(['in' => 'The name does not match.']),
                ])
                ->action(function (array $data) {
                    $deleter = app(GameDeleter::class);
                    $option = $data['option'];

                    if ($option === GameDeleter::EVERYTHING && $deleter->counts($this->record)['live'] > 0) {
                        Notification::make()->title('A round is live')->body('Wait for it to end, or choose Keep history.')->danger()->send();

                        return;
                    }

                    $deleter->delete($this->record, $option);
                    app(RoundScheduler::class)->generate();
                    Notification::make()->title('Done')->success()->send();

                    if ($option === GameDeleter::EVERYTHING) {
                        $this->redirect(GameResource::getUrl('index'));

                        return;
                    }

                    $this->record->refresh();
                    $this->fillForm();
                }),
        ];
    }

    /** Turning a game on or off changes which future rounds should exist. */
    protected function afterSave(): void
    {
        if ($this->record->wasChanged('active')) {
            app(RoundScheduler::class)->generate();
        }
    }
}
