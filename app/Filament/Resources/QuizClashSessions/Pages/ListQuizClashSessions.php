<?php

namespace App\Filament\Resources\QuizClashSessions\Pages;

use App\Filament\Resources\QuizClashSessions\QuizClashSessionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListQuizClashSessions extends ListRecords
{
    protected static string $resource = QuizClashSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
