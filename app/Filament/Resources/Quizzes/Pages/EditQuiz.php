<?php

namespace App\Filament\Resources\Quizzes\Pages;

use App\Filament\Resources\Quizzes\QuizResource;
use App\Games\QuizValidator;
use App\Support\QuizCsv;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class EditQuiz extends EditRecord
{
    protected static string $resource = QuizResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveTop')
                ->label('Save changes')
                ->icon('heroicon-o-check')
                ->action(fn () => $this->save()),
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
            Action::make('downloadCsv')
                ->label('Download CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => response()->streamDownload(
                    fn () => print (QuizCsv::export($this->getRecord())),
                    'quiz-'.$this->getRecord()->code.'.csv',
                    ['Content-Type' => 'text/csv; charset=UTF-8'],
                )),
            Action::make('uploadCsv')
                ->label('Upload CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalHeading('Replace all questions from a CSV')
                ->modalDescription('Download the CSV first to get the format (it holds this quiz\'s current questions, or an example if it has none). Edit it in Excel or Google Sheets, save as CSV UTF-8, and upload it. All 10 questions are replaced, and the quiz title is updated if the title column on the first row is filled; nothing changes if any row has a problem.')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV file')
                        ->required()
                        ->disk('local')
                        ->directory('quiz-imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', '.csv'])
                        ->maxSize(512),
                ])
                ->action(function (array $data): void {
                    $disk = Storage::disk('local');
                    $csv = (string) $disk->get($data['file']);
                    $disk->delete($data['file']);

                    $errors = QuizCsv::import($this->getRecord(), $csv);

                    if ($errors !== []) {
                        Notification::make()
                            ->title('Nothing was imported')
                            ->body(new HtmlString(collect($errors)->take(15)->map(fn (string $error): string => e($error))->implode('<br>')))
                            ->danger()
                            ->persistent()
                            ->send();

                        return;
                    }

                    $this->getRecord()->refresh();
                    $this->fillForm();
                    Notification::make()->title('10 questions imported')->success()->send();
                }),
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
