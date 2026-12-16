<?php

namespace App\Filament\Resources\QuizClashSessions\Tables;

use App\Enums\QuizClashStatus;
use App\Filament\Resources\QuizClashSessions\QuizClashSessionResource;
use App\Filament\Resources\QuizClashSessions\Schemas\QuizClashSessionForm;
use App\Models\QuizClashSession;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class QuizClashSessionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('starts_at')->label('Starts (IST)')->dateTime('j M Y, g:i A', config('vgames.site_timezone'))->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('players_count')->counts('players')->label('Players'),
                TextColumn::make('questions_count')->counts('questions')->label('Questions'),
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
                            ->helperText('The lobby opens 5 minutes earlier. The game takes about 10 minutes.')
                            ->rule(fn (): Closure => QuizClashSessionForm::noOverlap(null)),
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
            ]);
    }
}
