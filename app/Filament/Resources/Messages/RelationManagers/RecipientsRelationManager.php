<?php

namespace App\Filament\Resources\Messages\RelationManagers;

use App\Models\MessageRecipient;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Per-user read receipts for a message. */
class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'recipients';

    protected static ?string $title = 'Recipients';

    public function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');
        $needsConfirmation = fn (): bool => $this->getOwnerRecord()->requires_acknowledgement;

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('user.full_name')->label('User')->searchable(),
                TextColumn::make('user.email')->label('Email')->searchable(),
                TextColumn::make('read_at')->label('Opened')->dateTime('d M H:i', $tz)->placeholder('Not yet')->sortable(),
                IconColumn::make('confirmed')
                    ->state(fn (MessageRecipient $record): bool => $record->acknowledged_at !== null)
                    ->boolean()
                    ->visible($needsConfirmation),
                TextColumn::make('acknowledged_at')->label('Confirmed at')->dateTime('d M H:i', $tz)->placeholder('-')->visible($needsConfirmation),
            ])
            ->filters([
                TernaryFilter::make('read_at')->label('Opened')->nullable(),
            ])
            ->defaultSort('id');
    }
}
