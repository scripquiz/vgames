<?php

namespace App\Filament\Resources\QuizClashSessions\Pages;

use App\Filament\Resources\QuizClashSessions\Pages\Concerns\HasQuestionImport;
use App\Filament\Resources\QuizClashSessions\QuizClashSessionResource;
use App\Support\QuizClashSpreadsheet;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditQuizClashSession extends EditRecord
{
    use HasQuestionImport;

    protected static string $resource = QuizClashSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveTop')
                ->label(__('filament-panels::resources/pages/edit-record.form.actions.save.label'))
                ->submit('save')
                ->formId('form'),
            $this->downloadTemplateAction(),
            $this->exportQuestionsAction($this->getRecord()),
            $this->importQuestionsAction(function (string $path, string $extension): void {
                $session = $this->getRecord();

                if (QuizClashSpreadsheet::isLocked($session)) {
                    Notification::make()
                        ->title('Questions are locked')
                        ->body('This game has already started or has players, so its questions cannot be replaced.')
                        ->danger()
                        ->send();

                    return;
                }

                $errors = QuizClashSpreadsheet::import($session, $path, $extension);

                if ($errors !== []) {
                    $this->notifyImportFailed($errors);

                    return;
                }

                $session->refresh();
                $this->fillForm();
                Notification::make()->title($session->questions()->count().' questions imported')->success()->send();
            }),
            DeleteAction::make(),
        ];
    }
}
