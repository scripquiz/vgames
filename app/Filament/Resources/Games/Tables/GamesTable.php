<?php

namespace App\Filament\Resources\Games\Tables;

use App\Enums\PracticeAvailability;
use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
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
                ToggleColumn::make('active')
                    ->label('On')
                    ->disabled(fn (): bool => auth()->user()?->isSuperAdmin() !== true)
                    ->beforeStateUpdated(function (): void {
                        abort_unless(auth()->user()?->isSuperAdmin() === true, 403);
                    })
                    ->tooltip('Only a super admin can switch a game on or off.'),
                IconColumn::make('retired')
                    ->label('Rtd')
                    ->boolean()
                    ->toggleable(),
                IconColumn::make('counts_towards_overall')
                    ->label('Overall')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('practice_availability')
                    ->label('Mode')
                    ->badge()
                    ->formatStateUsing(fn (PracticeAvailability $state): string => $state->shortLabel())
                    ->tooltip(fn (PracticeAvailability $state): string => $state->label())
                    ->color(fn (PracticeAvailability $state): string => match ($state) {
                        PracticeAvailability::Always => 'success',
                        PracticeAvailability::AfterRound => 'warning',
                        PracticeAvailability::Off => 'danger',
                    }),
                TextColumn::make('sort_direction')
                    ->label('Better')
                    ->formatStateUsing(fn (SortDirection $state): string => $state->shortLabel())
                    ->tooltip(fn (SortDirection $state): string => $state->label()),
                TextColumn::make('score_rule')
                    ->label('Counts')
                    ->formatStateUsing(fn (ScoreRule $state): string => $state->shortLabel())
                    ->tooltip(fn (ScoreRule $state): string => $state->label()),
                TextColumn::make('attempts_per_round')
                    ->label('Att'),
                TextColumn::make('game_admins_count')
                    ->label('Adm')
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
