<?php

namespace App\Filament\Resources\Games\Tables;

use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class GamesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('slug')
                    ->searchable()
                    ->color('gray'),
                IconColumn::make('active')
                    ->boolean(),
                IconColumn::make('retired')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('sort_direction')
                    ->label('Better')
                    ->formatStateUsing(fn (SortDirection $state): string => $state->label()),
                TextColumn::make('score_rule')
                    ->label('Counts')
                    ->formatStateUsing(fn (ScoreRule $state): string => $state->label()),
                TextColumn::make('attempts_per_round')
                    ->label('Attempts'),
                TextColumn::make('game_admins_count')
                    ->label('Admins')
                    ->counts('gameAdmins'),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('active'),
                TernaryFilter::make('retired'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('name');
    }
}
