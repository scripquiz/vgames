<?php

namespace App\Filament\Resources\Quizzes\Pages;

use App\Filament\Resources\Quizzes\QuizResource;
use App\Games\QuizValidator;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\HtmlString;

class CreateQuiz extends CreateRecord
{
    protected static string $resource = QuizResource::class;

    protected function afterCreate(): void
    {
        $errors = QuizValidator::deactivateIfInvalid($this->getRecord());

        if ($errors === []) {
            return;
        }

        Notification::make()
            ->title('Quiz saved but not activated')
            ->body(new HtmlString(collect($errors)->map(fn (string $error): string => e($error))->implode('<br>')))
            ->warning()
            ->persistent()
            ->send();
    }
}
