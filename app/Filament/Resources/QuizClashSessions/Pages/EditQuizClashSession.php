<?php

namespace App\Filament\Resources\QuizClashSessions\Pages;

use App\Filament\Resources\QuizClashSessions\QuizClashSessionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuizClashSession extends EditRecord
{
    protected static string $resource = QuizClashSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
