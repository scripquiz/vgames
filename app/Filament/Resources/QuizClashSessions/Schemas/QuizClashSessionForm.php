<?php

namespace App\Filament\Resources\QuizClashSessions\Schemas;

use App\Enums\QuizClashStatus;
use App\Models\QuizClashSession;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class QuizClashSessionForm
{
    public const QUESTION_SECONDS_MIN = 15;

    public const QUESTION_SECONDS_MAX = 120;

    public const RESULT_SECONDS_MIN = 10;

    public const RESULT_SECONDS_MAX = 60;

    /** Temporary shift applied to question positions while a reorder is saved (column is a tinyint). */
    private const POSITION_OFFSET = 100;

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()
                ->columnSpanFull()
                ->columns()
                ->schema([
                    TextInput::make('title')->required()->maxLength(255),
                    DateTimePicker::make('starts_at')
                        ->label('Start time')
                        ->timezone(config('vgames.site_timezone'))
                        ->seconds(false)
                        ->required()
                        ->helperText(fn (Get $get): string => 'The lobby opens 5 minutes earlier. The game takes about '
                            .self::gameMinutes((int) $get('question_seconds'), (int) $get('result_seconds')).' minutes.')
                        ->rule(fn (?QuizClashSession $record, Get $get): Closure => self::noOverlap(
                            $record,
                            (int) ($get('question_seconds') ?: $record?->question_seconds),
                            (int) ($get('result_seconds') ?: $record?->result_seconds),
                        )),
                    FileUpload::make('music_path')
                        ->label('Lobby music')
                        ->disk('public')
                        ->directory('quiz-clash-music')
                        ->acceptedFileTypes(['audio/mpeg', 'audio/mp3'])
                        ->maxSize(7168)
                        ->helperText('Optional. MP3 only, up to 7 MB. Plays from the start of the track and loops while the lobby is open, fading in at the start and out over the last 5 seconds.'),
                    FileUpload::make('end_music_path')
                        ->label('End of game music')
                        ->disk('public')
                        ->directory('quiz-clash-music')
                        ->acceptedFileTypes(['audio/mpeg', 'audio/mp3'])
                        ->maxSize(7168)
                        ->helperText('Optional. MP3 only, up to 7 MB. Plays once when the final leaderboard appears.'),
                    TextInput::make('max_players')->numeric()->required()->default(100)->minValue(2)->maxValue(100),
                    TextInput::make('question_seconds')
                        ->label('Seconds to answer')
                        ->integer()
                        ->required()
                        ->default(50)
                        ->minValue(self::QUESTION_SECONDS_MIN)
                        ->maxValue(self::QUESTION_SECONDS_MAX)
                        ->live(onBlur: true)
                        ->disabled(fn (?QuizClashSession $record): bool => self::timingLocked($record))
                        ->helperText('Per question. A correct answer scores 100 plus the seconds left. Locked once the lobby opens.'),
                    TextInput::make('result_seconds')
                        ->label('Seconds on results')
                        ->integer()
                        ->required()
                        ->default(22)
                        ->minValue(self::RESULT_SECONDS_MIN)
                        ->maxValue(self::RESULT_SECONDS_MAX)
                        ->live(onBlur: true)
                        ->disabled(fn (?QuizClashSession $record): bool => self::timingLocked($record))
                        ->helperText('How long the answer and standings show before the next question. Locked once the lobby opens.'),
                ]),

            Section::make('Questions')
                ->description('Exactly 5 questions, shown in this order.')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('questions')
                        ->relationship(modifyQueryUsing: fn ($query) => $query->orderBy('position'))
                        ->hiddenLabel()
                        ->columns(2)
                        ->defaultItems(QuizClashSession::QUESTION_COUNT)
                        ->minItems(QuizClashSession::QUESTION_COUNT)
                        ->maxItems(QuizClashSession::QUESTION_COUNT)
                        ->addable(false)
                        ->deletable(false)
                        ->orderColumn('position')
                        ->saveRelationshipsUsing(fn (Repeater $component) => self::saveQuestions($component))
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => self::questionItemLabel($state))
                        ->mutateRelationshipDataBeforeFillUsing(function (array $data): array {
                            foreach (array_values($data['options'] ?? []) as $i => $option) {
                                $data['option_'.($i + 1)] = $option;
                            }
                            $data['correct'] = (int) ($data['correct_index'] ?? 0);

                            return $data;
                        })
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::toRecordData($data))
                        ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::toRecordData($data))
                        ->schema([
                            Textarea::make('question')->required()->rows(2)->columnSpanFull(),
                            self::optionInput(0),
                            self::optionInput(1),
                            self::optionInput(2),
                            self::optionInput(3),
                            Select::make('correct')
                                ->label('Correct option')
                                ->options([0 => 'Option 1', 1 => 'Option 2', 2 => 'Option 3', 3 => 'Option 4'])
                                ->live()
                                ->required(),
                            Textarea::make('explanation')->rows(2)->helperText('Optional. Shown with the answer.'),
                        ]),
                ]),
        ]);
    }

    /**
     * An option input that is highlighted green with a check mark while it is the chosen correct option.
     */
    private static function optionInput(int $index): TextInput
    {
        $isCorrect = fn (Get $get): bool => self::isCorrectOption($get('correct'), $index);

        return TextInput::make('option_'.($index + 1))
            ->label(fn (Get $get): string => 'Option '.($index + 1).($isCorrect($get) ? ' ✓ Correct' : ''))
            ->required()
            ->maxLength(255)
            ->suffixIcon(fn (Get $get): ?Heroicon => $isCorrect($get) ? Heroicon::CheckCircle : null)
            ->suffixIconColor('success')
            ->extraAttributes(fn (Get $get): array => $isCorrect($get)
                ? ['style' => 'box-shadow: 0 0 0 2px var(--success-500); background-color: color-mix(in oklab, var(--success-500) 10%, transparent);']
                : []);
    }

    private static function isCorrectOption(mixed $correct, int $index): bool
    {
        return filled($correct) && (int) $correct === $index;
    }

    /**
     * Collapsed question title: the question followed by its correct answer.
     *
     * @param  array<string, mixed>  $state
     */
    public static function questionItemLabel(array $state): ?string
    {
        $question = $state['question'] ?? null;

        if (blank($question)) {
            return null;
        }

        $correct = $state['correct'] ?? null;
        $answer = filled($correct) ? ($state['option_'.((int) $correct + 1)] ?? null) : null;

        return filled($answer) ? "{$question} — ✓ {$answer}" : $question;
    }

    /**
     * Timing cannot change once players may be in the lobby or the game is no longer scheduled.
     */
    public static function timingLocked(?QuizClashSession $record): bool
    {
        return $record !== null
            && ($record->status !== QuizClashStatus::Scheduled || now()->gte($record->lobbyOpensAt()));
    }

    /**
     * Whole minutes a game runs for, rounded up, with the default timing for blank values.
     */
    public static function gameMinutes(int $questionSeconds, int $resultSeconds): int
    {
        $cycle = ($questionSeconds ?: 50) + ($resultSeconds ?: 22);

        return (int) ceil(QuizClashSession::QUESTION_COUNT * $cycle / 60);
    }

    /**
     * A game occupies its lobby (5 min before) through its end plus a short linger.
     * Blank timing falls back to the longest allowed, so an unknown length never slips past the check.
     */
    public static function noOverlap(?QuizClashSession $record, int $questionSeconds = 0, int $resultSeconds = 0): Closure
    {
        $cycle = ($questionSeconds ?: self::QUESTION_SECONDS_MAX) + ($resultSeconds ?: self::RESULT_SECONDS_MAX);

        return function (string $attribute, mixed $value, Closure $fail) use ($record, $cycle): void {
            $start = Carbon::parse($value);
            $from = $start->copy()->subMinutes(QuizClashSession::LOBBY_MINUTES);
            $to = $start->copy()->addSeconds(QuizClashSession::QUESTION_COUNT * $cycle)->addMinutes(2);

            $clash = QuizClashSession::query()
                ->where('status', '!=', QuizClashStatus::Cancelled)
                ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                ->whereBetween('starts_at', [$from->copy()->subMinutes(20), $to->copy()->addMinutes(20)])
                ->get()
                ->contains(fn (QuizClashSession $other): bool => $other->lobbyOpensAt()->lt($to)
                    && $other->endsAt()->addMinutes(2)->gt($from));

            if ($clash) {
                $fail('This overlaps another Quiz Clash game. Only one game can run at a time.');
            }
        };
    }

    /**
     * Saves the questions after moving the current positions out of range, so a reorder
     * never collides with the unique (session, position) index while rows are renumbered.
     */
    private static function saveQuestions(Repeater $component): void
    {
        DB::transaction(function () use ($component): void {
            $component->getRelationship()->update(['position' => DB::raw('position + '.self::POSITION_OFFSET)]);

            foreach ($component->getCachedExistingRecords() as $question) {
                $question->position += self::POSITION_OFFSET;
                $question->syncOriginalAttribute('position');
            }

            $component->saveToRelationship();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toRecordData(array $data): array
    {
        $data['options'] = [$data['option_1'], $data['option_2'], $data['option_3'], $data['option_4']];
        $data['correct_index'] = (int) $data['correct'];
        unset($data['option_1'], $data['option_2'], $data['option_3'], $data['option_4'], $data['correct']);

        return $data;
    }
}
