<?php

namespace App\Filament\Resources\QuizClashLobbyMessages\Schemas;

use App\Enums\QuizClashLobbyMessageType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class QuizClashLobbyMessageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->description('Shown one at a time, 20 seconds each, from 10 minutes before a game starts. Write in any language.')
                    ->columns(2)
                    ->schema(self::fields()),
            ]);
    }

    /**
     * The message fields, shared with the lobby messages repeater on the game form.
     *
     * @return array<int, mixed>
     */
    public static function fields(): array
    {
        return [
            Select::make('type')
                ->options(QuizClashLobbyMessageType::options())
                ->default(QuizClashLobbyMessageType::Announcement->value)
                ->required()
                ->native(false),
            Toggle::make('is_active')
                ->label('Active')
                ->default(true)
                ->inline(false),
            Textarea::make('body')
                ->label('Message')
                ->required()
                ->maxLength(500)
                ->rows(3)
                ->columnSpanFull(),
            TextInput::make('reference')
                ->label('Reference or author')
                ->helperText('Optional. For a verse, e.g. Psalm 119:105; for a quote, who said it.')
                ->maxLength(120)
                ->columnSpanFull(),
        ];
    }
}
