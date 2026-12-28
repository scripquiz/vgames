<?php

namespace App\Filament\Resources\QuizClashSessions\Pages;

use App\Filament\Resources\QuizClashSessions\Pages\Concerns\HasQuestionImport;
use App\Filament\Resources\QuizClashSessions\QuizClashSessionResource;
use App\Support\QuizClashSpreadsheet;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateQuizClashSession extends CreateRecord
{
    use HasQuestionImport;

    protected static string $resource = QuizClashSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createTop')
                ->label(__('filament-panels::resources/pages/create-record.form.actions.create.label'))
                ->submit('create')
                ->formId('form'),
            $this->downloadTemplateAction(),
            $this->importQuestionsAction(function (string $path, string $extension): void {
                $parsed = QuizClashSpreadsheet::parse($path, $extension);

                if ($parsed['errors'] !== []) {
                    $this->notifyImportFailed($parsed['errors']);

                    return;
                }

                $state = $this->form->getRawState();
                $state['questions'] = $parsed['questions'];

                if ($parsed['title'] !== null) {
                    $state['title'] = $parsed['title'];
                }

                $this->form->fill($state);
                Notification::make()->title(count($parsed['questions']).' questions loaded. Review them, then create the game.')->success()->send();
            }),
        ];
    }
}
