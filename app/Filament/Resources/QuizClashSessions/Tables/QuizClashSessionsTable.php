<?php

namespace App\Filament\Resources\QuizClashSessions\Tables;

use App\Enums\QuizClashStatus;
use App\Models\QuizClashSession;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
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
