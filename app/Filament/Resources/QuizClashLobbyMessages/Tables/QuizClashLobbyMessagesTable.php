<?php

namespace App\Filament\Resources\QuizClashLobbyMessages\Tables;

use App\Enums\QuizClashLobbyMessageType;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class QuizClashLobbyMessagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (QuizClashLobbyMessageType $state): string => $state->label())
                    ->color(fn (QuizClashLobbyMessageType $state): string => $state->color()),
                TextColumn::make('body')->label('Message')->limit(80)->wrap()->searchable(),
                TextColumn::make('reference')->searchable()->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->reorderable('position')
            ->defaultSort('position')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
