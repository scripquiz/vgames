<?php

namespace App\Filament\Resources\QuizClashSessions;

use App\Filament\Resources\QuizClashSessions\Pages\CreateQuizClashSession;
use App\Filament\Resources\QuizClashSessions\Pages\EditQuizClashSession;
use App\Filament\Resources\QuizClashSessions\Pages\ListQuizClashSessions;
use App\Filament\Resources\QuizClashSessions\RelationManagers\PlayersRelationManager;
use App\Filament\Resources\QuizClashSessions\Schemas\QuizClashSessionForm;
use App\Filament\Resources\QuizClashSessions\Tables\QuizClashSessionsTable;
use App\Models\QuizClashSession;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class QuizClashSessionResource extends Resource
{
    protected static ?string $model = QuizClashSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Quiz Clash game';

    protected static ?string $pluralModelLabel = 'Quiz Clash games';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return QuizClashSessionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return QuizClashSessionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PlayersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuizClashSessions::route('/'),
            'create' => CreateQuizClashSession::route('/create'),
            'edit' => EditQuizClashSession::route('/{record}/edit'),
        ];
    }
}
