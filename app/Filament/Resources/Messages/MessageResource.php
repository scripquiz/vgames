<?php

namespace App\Filament\Resources\Messages;

use App\Filament\Resources\Messages\Pages\CreateMessage;
use App\Filament\Resources\Messages\Pages\ListMessages;
use App\Filament\Resources\Messages\Pages\ViewMessage;
use App\Filament\Resources\Messages\RelationManagers\RecipientsRelationManager;
use App\Models\Message;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Messages sent to all approved users or to chosen users, with read and acknowledgement receipts. */
class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Community';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->required()
                    ->maxLength(120)
                    ->columnSpanFull(),
                Textarea::make('body')
                    ->label('Message')
                    ->required()
                    ->rows(6)
                    ->maxLength(5000)
                    ->columnSpanFull(),
                TextInput::make('link_url')
                    ->label('Link (optional)')
                    ->url()
                    ->maxLength(2048),
                TextInput::make('link_label')
                    ->label('Link text')
                    ->maxLength(60)
                    ->requiredWith('link_url'),
                Select::make('audience')
                    ->options(Message::AUDIENCES)
                    ->default(Message::ALL)
                    ->live()
                    ->required(),
                Toggle::make('requires_acknowledgement')
                    ->label('Ask users to confirm they read it')
                    ->helperText('Shows an "I have read this" button and records when it is pressed.'),
                Select::make('recipient_ids')
                    ->label('Users')
                    ->multiple()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => User::query()->approved()
                        ->where(fn ($query) => $query->where('full_name', 'like', "%{$search}%")
                            ->orWhere('leaderboard_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"))
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (User $user): array => [$user->id => "{$user->full_name} ({$user->email})"])
                        ->all())
                    ->getOptionLabelsUsing(fn (array $values): array => User::query()->whereIn('id', $values)->get()
                        ->mapWithKeys(fn (User $user): array => [$user->id => "{$user->full_name} ({$user->email})"])
                        ->all())
                    ->visible(fn ($get): bool => $get('audience') === Message::SELECTED)
                    ->required(fn ($get): bool => $get('audience') === Message::SELECTED)
                    ->dehydrated(false)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount([
                'recipients',
                'recipients as opened_count' => fn ($q) => $q->whereNotNull('read_at'),
                'recipients as acknowledged_count' => fn ($q) => $q->whereNotNull('acknowledged_at'),
            ]))
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('audience')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Message::AUDIENCES[$state] ?? $state),
                TextColumn::make('recipients_count')->label('Sent to'),
                TextColumn::make('opened_count')->label('Opened'),
                TextColumn::make('acknowledged_count')
                    ->label('Confirmed')
                    ->placeholder('-')
                    ->formatStateUsing(fn ($state, Message $record): string => $record->requires_acknowledgement ? (string) $state : '-'),
                TextColumn::make('sent_at')->label('Sent')->dateTime('d M H:i', $tz),
            ])
            ->recordActions([
                ViewAction::make(),
                DeleteAction::make()
                    ->after(fn (Message $record) => activity('messages')
                        ->performedOn($record)
                        ->causedBy(auth()->user())
                        ->log("Deleted message '{$record->title}'")),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            RecipientsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessages::route('/'),
            'create' => CreateMessage::route('/create'),
            'view' => ViewMessage::route('/{record}'),
        ];
    }
}
