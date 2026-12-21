<?php

namespace App\Filament\Resources\Feedback;

use App\Filament\Resources\Feedback\Pages\ListFeedback;
use App\Models\Feedback;
use App\Models\Message;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Messages from the Contact page and the beta ribbon, for super admins: read, reply, mark as read. */
class FeedbackResource extends Resource
{
    protected static ?string $model = Feedback::class;

    protected static ?string $modelLabel = 'received message';

    protected static ?string $pluralModelLabel = 'received messages';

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
                    ->description(fn (Feedback $record): ?string => $record->subject, position: 'above')
                    ->limit(80)
                    ->tooltip(fn (Feedback $record): string => $record->message)
                    ->wrap()
                    ->searchable(['subject', 'message']),
                TextColumn::make('category')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Feedback::LABELS[$state] ?? $state),
                TextColumn::make('sender')
                    ->state(fn (Feedback $record): string => $record->senderName())
                    ->searchable(['name', 'email']),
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
                SelectFilter::make('category')
                    ->options(Feedback::LABELS),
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
                ViewAction::make(),
                static::inboxReplyAction(),
                static::emailReplyAction(),
                Action::make('markRead')
                    ->label('Mark read')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (Feedback $record): bool => $record->read_at === null && (bool) auth()->user()?->can('update', $record))
                    ->action(fn (Feedback $record) => $record->update(['read_at' => now()])),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('sender')
                    ->label('From')
                    ->state(fn (Feedback $record): string => $record->senderName()),
                TextEntry::make('reply_email')
                    ->label('Email')
                    ->state(fn (Feedback $record): ?string => $record->replyEmail())
                    ->copyable()
                    ->placeholder('Not given'),
                TextEntry::make('category')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Feedback::LABELS[$state] ?? $state),
                TextEntry::make('created_at')
                    ->label('Sent')
                    ->dateTime('d M Y H:i', config('vgames.site_timezone')),
                TextEntry::make('subject')
                    ->placeholder('No subject')
                    ->columnSpanFull(),
                TextEntry::make('message')
                    ->extraAttributes(['class' => 'whitespace-pre-line'])
                    ->columnSpanFull(),
                TextEntry::make('page_url')
                    ->label('Page')
                    ->visible(fn (Feedback $record): bool => $record->page_url !== null)
                    ->columnSpanFull(),
            ]);
    }

    /** Approved users are answered in their site Inbox, like any other admin message. */
    protected static function inboxReplyAction(): Action
    {
        return Action::make('reply')
            ->label('Reply')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (Feedback $record): bool => $record->canReplyToInbox() && (bool) auth()->user()?->can('update', $record))
            ->modalHeading(fn (Feedback $record): string => "Reply to {$record->senderName()}")
            ->modalDescription('The reply goes to their Inbox on the site.')
            ->modalSubmitActionLabel('Send reply')
            ->fillForm(fn (Feedback $record): array => ['title' => $record->replySubject()])
            ->schema([
                TextInput::make('title')
                    ->required()
                    ->maxLength(120),
                Textarea::make('body')
                    ->label('Message')
                    ->required()
                    ->rows(6)
                    ->maxLength(5000),
            ])
            ->action(function (Feedback $record, array $data): void {
                $message = Message::create([
                    'title' => $data['title'],
                    'body' => $data['body'],
                    'audience' => Message::SELECTED,
                    'requires_acknowledgement' => false,
                    'created_by' => auth()->id(),
                ]);

                $count = $message->sendTo([$record->user_id]);

                activity('messages')
                    ->performedOn($message)
                    ->causedBy(auth()->user())
                    ->withProperties(['audience' => $message->audience, 'recipients' => $count, 'requires_acknowledgement' => $message->requires_acknowledgement])
                    ->log("Sent message '{$message->title}' to {$count} user(s)");

                $record->update(['read_at' => $record->read_at ?? now()]);

                Notification::make()->title('Reply sent')->success()->send();
            });
    }

    /** Guests and users who are not approved yet have no Inbox, so open the admin's email app. */
    protected static function emailReplyAction(): Action
    {
        return Action::make('replyByEmail')
            ->label('Reply by email')
            ->icon(Heroicon::OutlinedEnvelope)
            ->visible(fn (Feedback $record): bool => ! $record->canReplyToInbox() && $record->replyEmail() !== null)
            ->url(fn (Feedback $record): ?string => $record->replyMailto());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeedback::route('/'),
        ];
    }
}
