<?php

namespace App\Filament\Resources\QuizClashSessions\Pages\Concerns;

use App\Models\QuizClashSession;
use App\Support\QuizClashSpreadsheet;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

trait HasQuestionImport
{
    protected function downloadTemplateAction(): Action
    {
        return Action::make('downloadTemplate')
            ->label('Download template')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->action(fn () => response()->streamDownload(
                fn () => print (QuizClashSpreadsheet::template()),
                'quiz-clash-template.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            ));
    }

    protected function exportQuestionsAction(QuizClashSession $session): Action
    {
        return Action::make('exportQuestions')
            ->label('Export questions')
            ->icon('heroicon-o-document-arrow-down')
            ->color('gray')
            ->disabled(fn (): bool => ! $session->questions()->exists())
            ->action(fn () => response()->streamDownload(
                fn () => print (QuizClashSpreadsheet::export($session)),
                'quiz-clash-'.(Str::slug($session->title) ?: $session->getKey()).'.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            ));
    }

    /**
     * @param  callable(string, string): void  $handle  receives the stored path and its extension
     */
    protected function importQuestionsAction(callable $handle): Action
    {
        return Action::make('importQuestions')
            ->label('Import questions')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->modalHeading('Import the questions from a spreadsheet')
            ->modalDescription('Use the template (.xlsx) or a CSV UTF-8 file with the same columns. 5 to 10 questions are required (one per row, played in that order), and "correct" is the option number 1 to 4. The optional "type" column can be true_false (2 options, correct 1 or 2) or order (4 items in the right order, correct left blank) or pick_all (4 options, correct lists every right one, e.g. 1,3) or match (each option cell is a pair typed as left = right, correct left blank); blank means multiple choice. The title is used if the first row has one. Nothing changes if any row has a problem.')
            ->schema([
                FileUpload::make('file')
                    ->label('Spreadsheet (.xlsx or .csv)')
                    ->required()
                    ->disk('local')
                    ->directory('quiz-clash-imports')
                    ->acceptedFileTypes([
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                        '.xlsx', '.csv',
                    ])
                    ->maxSize(512),
            ])
            ->action(function (array $data) use ($handle): void {
                $disk = Storage::disk('local');
                $stored = $data['file'];

                try {
                    $handle($disk->path($stored), pathinfo($stored, PATHINFO_EXTENSION));
                } finally {
                    $disk->delete($stored);
                }
            });
    }

    /**
     * @param  list<string>  $errors
     */
    protected function notifyImportFailed(array $errors): void
    {
        Notification::make()
            ->title('Nothing was imported')
            ->body(new HtmlString(collect($errors)->take(15)->map(fn (string $error): string => e($error))->implode('<br>')))
            ->danger()
            ->persistent()
            ->send();
    }
}
