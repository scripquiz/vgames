<?php

namespace App\Filament\Resources\Quizzes\Pages;

use App\Filament\Resources\Quizzes\QuizResource;
use App\Games\QuizValidator;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

class EditQuiz extends EditRecord
{
    protected static string $resource = QuizResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Check & preview')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->modalHeading(fn (): string => 'Quiz '.$this->getRecord()->code)
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Close')
                ->modalContent(fn (): View => view('filament.quiz-preview', [
                    'errors' => QuizValidator::errors($this->getRecord()),
                    'questions' => $this->getRecord()->questions()->get(),
                ])),
            DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $errors = QuizValidator::deactivateIfInvalid($this->getRecord());

        if ($errors === []) {
            return;
        }

        $this->getRecord()->refresh();
        $this->fillForm();

        Notification::make()
            ->title('Quiz saved but not activated')
            ->body(new HtmlString(collect($errors)->map(fn (string $error): string => e($error))->implode('<br>')))
            ->warning()
            ->persistent()
            ->send();
    }
}
