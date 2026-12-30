<?php

namespace App\Filament\Resources\QuizClashLobbyMessages\Pages;

use App\Filament\Resources\QuizClashLobbyMessages\QuizClashLobbyMessageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuizClashLobbyMessage extends EditRecord
{
    protected static string $resource = QuizClashLobbyMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
