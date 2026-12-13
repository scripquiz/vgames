<?php

namespace App\Filament\Resources\Feedback;

use App\Filament\Resources\Feedback\Pages\ListFeedback;
use App\Models\Feedback;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Beta feedback sent from the ribbon: read it and mark it as read. */
class FeedbackResource extends Resource
{
    protected static ?string $model = Feedback::class;

    protected static ?string $modelLabel = 'feedback';

    protected static ?string $pluralModelLabel = 'feedback';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Community';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $unread = Feedback::whereNull('read_at')->count();

        return $unread > 0 ? (string) $unread : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->columns([
                IconColumn::make('read_at')
                    ->label('Read')
                    ->boolean(),
                TextColumn::make('message')
                    ->limit(80)
                    ->tooltip(fn (Feedback $record): string => $record->message)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('category')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Feedback::CATEGORIES[$state] ?? $state),
                TextColumn::make('sender')
                    ->state(fn (Feedback $record): string => $record->user?->leaderboard_name ?? $record->email ?? 'Anonymous'),
                TextColumn::make('page_url')
                    ->label('Page')
                    ->limit(40)
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Sent')
                    ->dateTime('d M H:i', $tz)
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('unread')
                    ->label('Unread only')
                    ->queries(
                        true: fn (Builder $q) => $q->whereNull('read_at'),
                        false: fn (Builder $q) => $q->whereNotNull('read_at'),
                        blank: fn (Builder $q) => $q,
                    )
                    ->default(true),
            ])
            ->recordActions([
                Action::make('markRead')
                    ->label('Mark read')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (Feedback $record): bool => $record->read_at === null && (bool) auth()->user()?->can('update', $record))
                    ->action(fn (Feedback $record) => $record->update(['read_at' => now()])),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeedback::route('/'),
        ];
    }
}
