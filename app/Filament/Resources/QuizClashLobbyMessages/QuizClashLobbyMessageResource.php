<?php

namespace App\Filament\Resources\QuizClashLobbyMessages;

use App\Filament\Resources\QuizClashLobbyMessages\Pages\CreateQuizClashLobbyMessage;
use App\Filament\Resources\QuizClashLobbyMessages\Pages\EditQuizClashLobbyMessage;
use App\Filament\Resources\QuizClashLobbyMessages\Pages\ListQuizClashLobbyMessages;
use App\Filament\Resources\QuizClashLobbyMessages\Schemas\QuizClashLobbyMessageForm;
use App\Filament\Resources\QuizClashLobbyMessages\Tables\QuizClashLobbyMessagesTable;
use App\Models\QuizClashLobbyMessage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * The default Quiz Clash lobby messages, shown before every game that has no
 * messages of its own. A game's own messages are edited on the game's form.
 */
class QuizClashLobbyMessageResource extends Resource
{
    protected static ?string $model = QuizClashLobbyMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Quiz Clash lobby messages';

    protected static ?string $modelLabel = 'lobby message';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'body';

    public static function form(Schema $schema): Schema
    {
        return QuizClashLobbyMessageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return QuizClashLobbyMessagesTable::configure($table);
    }

    /**
     * @return Builder<QuizClashLobbyMessage>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->defaults();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuizClashLobbyMessages::route('/'),
            'create' => CreateQuizClashLobbyMessage::route('/create'),
            'edit' => EditQuizClashLobbyMessage::route('/{record}/edit'),
        ];
    }
}
