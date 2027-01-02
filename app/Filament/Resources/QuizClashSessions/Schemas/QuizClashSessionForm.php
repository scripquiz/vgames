<?php

namespace App\Filament\Resources\QuizClashSessions\Schemas;

use App\Enums\QuizClashQuestionType;
use App\Enums\QuizClashStatus;
use App\Filament\Resources\QuizClashLobbyMessages\Schemas\QuizClashLobbyMessageForm;
use App\Models\QuizClashSession;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
                            .self::gameMinutes((int) $get('question_seconds'), (int) $get('result_seconds'), self::formQuestionCount($get)).' minutes.')
                        ->rule(fn (?QuizClashSession $record, Get $get): Closure => self::noOverlap(
                            $record,
                            (int) ($get('question_seconds') ?: $record?->question_seconds),
                            (int) ($get('result_seconds') ?: $record?->result_seconds),
                            self::formQuestionCount($get) ?: (int) $record?->questionCount(),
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
                ->description(QuizClashSession::MIN_QUESTIONS.' to '.QuizClashSession::MAX_QUESTIONS.' questions, shown in this order. The number is locked once the lobby opens.')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('questions')
                        ->relationship(modifyQueryUsing: fn ($query) => $query->orderBy('position'))
                        ->hiddenLabel()
                        ->columns(2)
                        ->defaultItems(QuizClashSession::MIN_QUESTIONS)
                        ->minItems(QuizClashSession::MIN_QUESTIONS)
                        ->maxItems(QuizClashSession::MAX_QUESTIONS)
                        ->addActionLabel('Add question')
                        ->addable(fn (?QuizClashSession $record): bool => ! self::timingLocked($record))
                        ->deletable(fn (?QuizClashSession $record): bool => ! self::timingLocked($record))
                        ->orderColumn('position')
                        ->saveRelationshipsUsing(fn (Repeater $component) => self::saveQuestions($component))
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => self::questionItemLabel($state))
                        ->mutateRelationshipDataBeforeFillUsing(function (array $data): array {
                            foreach (array_values($data['options'] ?? []) as $i => $option) {
                                $data['option_'.($i + 1)] = $option;
                            }
                            foreach (array_values($data['matches'] ?? []) as $i => $match) {
                                $data['match_'.($i + 1)] = $match;
                            }
                            $data['correct'] = (int) ($data['correct_index'] ?? 0);
                            $data['correct_set'] = array_map('strval', (array) ($data['correct_indexes'] ?? [$data['correct']]));
                            $data['type'] = self::typeOf($data['type'] ?? null)->value;

                            return $data;
                        })
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::toRecordData($data))
                        ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::toRecordData($data))
                        ->schema([
                            Select::make('type')
                                ->label('Question type')
                                ->options(QuizClashQuestionType::options())
                                ->default(QuizClashQuestionType::Choice->value)
                                ->selectablePlaceholder(false)
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                                    if (self::typeOf($state) === QuizClashQuestionType::TrueFalse) {
                                        $set('option_1', filled($get('option_1')) ? $get('option_1') : 'True');
                                        $set('option_2', filled($get('option_2')) ? $get('option_2') : 'False');
                                        if ((int) $get('correct') > 1) {
                                            $set('correct', null);
                                        }
                                    }
                                })
                                ->helperText(fn (Get $get): string => match (self::typeOf($get('type'))) {
                                    QuizClashQuestionType::TrueFalse => 'Players pick True or False.',
                                    QuizClashQuestionType::PickAll => 'Tick every correct option (1 to 4). Points only if a player picks exactly these.',
                                    QuizClashQuestionType::Order => 'Enter the 4 items in the correct order. Players see them shuffled and tap them in order. Points only for the exact order.',
                                    QuizClashQuestionType::MatchPairs => 'Type each pair on the same row. Players see the right side shuffled. Points only if all 4 pairs are right.',
                                    default => 'Players pick one of 4 options.',
                                })
                                ->columnSpanFull(),
                            Textarea::make('question')->required()->rows(2)->columnSpanFull(),
                            self::optionInput(0),
                            self::matchInput(0),
                            self::optionInput(1),
                            self::matchInput(1),
                            self::optionInput(2),
                            self::matchInput(2),
                            self::optionInput(3),
                            self::matchInput(3),
                            Select::make('correct')
                                ->label('Correct option')
                                ->options(fn (Get $get): array => self::typeOf($get('type')) === QuizClashQuestionType::TrueFalse
                                    ? [0 => filled($get('option_1')) ? $get('option_1') : 'True', 1 => filled($get('option_2')) ? $get('option_2') : 'False']
                                    : [0 => 'Option 1', 1 => 'Option 2', 2 => 'Option 3', 3 => 'Option 4'])
                                ->hidden(fn (Get $get): bool => in_array(self::typeOf($get('type')), [QuizClashQuestionType::Order, QuizClashQuestionType::PickAll, QuizClashQuestionType::MatchPairs], true))
                                ->live()
                                ->required(),
                            CheckboxList::make('correct_set')
                                ->label('Correct options')
                                ->options(['0' => 'Option 1', '1' => 'Option 2', '2' => 'Option 3', '3' => 'Option 4'])
                                ->columns(4)
                                ->visible(fn (Get $get): bool => self::typeOf($get('type')) === QuizClashQuestionType::PickAll)
                                ->live()
                                ->required()
                                ->minItems(1),
                            Textarea::make('explanation')->rows(2)->helperText('Optional. Shown with the answer.'),
                        ]),
                ]),

            Section::make('Lobby messages')
                ->description('Shown one at a time, 20 seconds each, from 10 minutes before the start. Leave empty to use the default lobby messages.')
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    Repeater::make('lobbyMessages')
                        ->relationship(modifyQueryUsing: fn ($query) => $query->orderBy('position'))
                        ->hiddenLabel()
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('Add message')
                        ->orderColumn('position')
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => filled($state['body'] ?? null) ? Str::limit((string) $state['body'], 60) : null)
                        ->schema(QuizClashLobbyMessageForm::fields()),
                ]),
        ]);
    }

    /**
     * An option input that is highlighted green with a check mark while it is the chosen correct option.
     */
    private static function optionInput(int $index): TextInput
    {
        $isOrder = fn (Get $get): bool => self::typeOf($get('type')) === QuizClashQuestionType::Order;
        $isCorrect = fn (Get $get): bool => match (self::typeOf($get('type'))) {
            QuizClashQuestionType::Order, QuizClashQuestionType::MatchPairs => false,
            QuizClashQuestionType::PickAll => in_array($index, array_map('intval', (array) $get('correct_set')), true),
            default => self::isCorrectOption($get('correct'), $index),
        };

        return TextInput::make('option_'.($index + 1))
            ->label(function (Get $get) use ($index, $isOrder, $isCorrect): string {
                if ($isOrder($get)) {
                    return 'Item '.($index + 1).match ($index) {
                        0 => ' (first)',
                        QuizClashQuestionType::ORDER_ITEMS - 1 => ' (last)',
                        default => '',
                    };
                }

                if (self::isMatch($get)) {
                    return 'Left side '.($index + 1);
                }

                return 'Option '.($index + 1).($isCorrect($get) ? ' ✓ Correct' : '');
            })
            ->hidden(fn (Get $get): bool => $index >= self::typeOf($get('type'))->optionCount())
            ->required()
            ->maxLength(255)
            ->rule('not_regex:/=/', fn (Get $get): bool => self::isMatch($get))
            ->rule(self::differentRule('option_', $index), fn (Get $get): bool => self::isMatch($get))
            ->validationMessages(['not_regex' => 'The left side cannot contain "=".'])
            ->suffixIcon(fn (Get $get): ?Heroicon => $isCorrect($get) ? Heroicon::CheckCircle : null)
            ->suffixIconColor('success')
            ->extraAttributes(fn (Get $get): array => $isCorrect($get)
                ? ['style' => 'box-shadow: 0 0 0 2px var(--success-500); background-color: color-mix(in oklab, var(--success-500) 10%, transparent);']
                : []);
    }

    /**
     * The right side of a match pair, beside its left side (only for match questions).
     */
    private static function matchInput(int $index): TextInput
    {
        return TextInput::make('match_'.($index + 1))
            ->label('= Its correct match')
            ->visible(fn (Get $get): bool => self::isMatch($get))
            ->required()
            ->maxLength(255)
            ->rule(self::differentRule('match_', $index));
    }

    private static function isMatch(Get $get): bool
    {
        return self::typeOf($get('type')) === QuizClashQuestionType::MatchPairs;
    }

    /**
     * Two pairs sharing a side would have no single right answer, so each side must be different.
     */
    private static function differentRule(string $prefix, int $index): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $prefix, $index): void {
            $normalise = fn (mixed $text): string => mb_strtolower(trim((string) $text));

            for ($i = 0; $i < $index; $i++) {
                if ($normalise($get($prefix.($i + 1))) === $normalise($value)) {
                    $fail('Each side of a match must be different.');

                    return;
                }
            }
        };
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

        if (self::typeOf($state['type'] ?? null) === QuizClashQuestionType::Order) {
            $items = array_filter(array_map(
                fn (int $n): mixed => $state['option_'.$n] ?? null,
                range(1, QuizClashQuestionType::ORDER_ITEMS),
            ), 'filled');

            return $items === [] ? $question : "{$question} — ✓ ".implode(' → ', $items);
        }

        if (self::typeOf($state['type'] ?? null) === QuizClashQuestionType::PickAll) {
            $answers = array_filter(array_map(
                fn (mixed $i): mixed => $state['option_'.((int) $i + 1)] ?? null,
                (array) ($state['correct_set'] ?? []),
            ), 'filled');

            return $answers === [] ? $question : "{$question} — ✓ ".implode(', ', $answers);
        }

        if (self::typeOf($state['type'] ?? null) === QuizClashQuestionType::MatchPairs) {
            $pairs = [];
            foreach (range(1, QuizClashQuestionType::MATCH_PAIRS) as $n) {
                if (filled($state['option_'.$n] ?? null) && filled($state['match_'.$n] ?? null)) {
                    $pairs[] = $state['option_'.$n].' = '.$state['match_'.$n];
                }
            }

            return $pairs === [] ? $question : "{$question} — ✓ ".implode(', ', $pairs);
        }

        $correct = $state['correct'] ?? null;
        $answer = filled($correct) ? ($state['option_'.((int) $correct + 1)] ?? null) : null;

        return filled($answer) ? "{$question} — ✓ {$answer}" : $question;
    }

    /**
     * The question type held in form state, which may be the enum, its value or blank.
     */
    private static function typeOf(mixed $type): QuizClashQuestionType
    {
        if ($type instanceof QuizClashQuestionType) {
            return $type;
        }

        return QuizClashQuestionType::tryFrom((string) $type) ?? QuizClashQuestionType::Choice;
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
    public static function gameMinutes(int $questionSeconds, int $resultSeconds, int $questionCount = 0): int
    {
        $cycle = ($questionSeconds ?: 50) + ($resultSeconds ?: 22);

        return (int) ceil(($questionCount ?: QuizClashSession::MIN_QUESTIONS) * $cycle / 60);
    }

    /**
     * The number of questions currently in the form's repeater.
     */
    private static function formQuestionCount(Get $get): int
    {
        $questions = $get('questions');

        return is_array($questions) ? count($questions) : 0;
    }

    /**
     * A game occupies its lobby (5 min before) through its end plus a short linger.
     * Blank timing or question count falls back to the longest allowed, so an unknown length never slips past the check.
     */
    public static function noOverlap(?QuizClashSession $record, int $questionSeconds = 0, int $resultSeconds = 0, int $questionCount = 0): Closure
    {
        $cycle = ($questionSeconds ?: self::QUESTION_SECONDS_MAX) + ($resultSeconds ?: self::RESULT_SECONDS_MAX);
        $totalSeconds = ($questionCount ?: QuizClashSession::MAX_QUESTIONS) * $cycle;

        return function (string $attribute, mixed $value, Closure $fail) use ($record, $totalSeconds): void {
            $start = Carbon::parse($value);
            $from = $start->copy()->subMinutes(QuizClashSession::LOBBY_MINUTES);
            $to = $start->copy()->addSeconds($totalSeconds)->addMinutes(2);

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
    public static function toRecordData(array $data): array
    {
        $type = self::typeOf($data['type'] ?? null);

        $data['type'] = $type->value;
        $data['options'] = match ($type) {
            QuizClashQuestionType::TrueFalse => [
                filled($data['option_1'] ?? null) ? $data['option_1'] : 'True',
                filled($data['option_2'] ?? null) ? $data['option_2'] : 'False',
            ],
            default => [$data['option_1'] ?? '', $data['option_2'] ?? '', $data['option_3'] ?? '', $data['option_4'] ?? ''],
        };
        $data['correct_index'] = match ($type) {
            QuizClashQuestionType::Order, QuizClashQuestionType::MatchPairs => 0,
            QuizClashQuestionType::TrueFalse => min(1, max(0, (int) ($data['correct'] ?? 0))),
            QuizClashQuestionType::PickAll => self::correctSetFrom($data['correct_set'] ?? [])[0] ?? 0,
            default => (int) ($data['correct'] ?? 0),
        };
        $data['correct_indexes'] = $type === QuizClashQuestionType::PickAll ? self::correctSetFrom($data['correct_set'] ?? []) : null;
        $data['matches'] = $type === QuizClashQuestionType::MatchPairs
            ? array_map(fn (int $n): string => (string) ($data['match_'.$n] ?? ''), range(1, QuizClashQuestionType::MATCH_PAIRS))
            : null;
        unset($data['match_1'], $data['match_2'], $data['match_3'], $data['match_4']);
        unset($data['option_1'], $data['option_2'], $data['option_3'], $data['option_4'], $data['correct'], $data['correct_set']);

        return $data;
    }

    /**
     * Sorted, unique option indexes (0-3) from the ticked correct options.
     *
     * @return list<int>
     */
    private static function correctSetFrom(mixed $set): array
    {
        $indexes = array_values(array_unique(array_filter(
            array_map('intval', (array) $set),
            fn (int $i): bool => $i >= 0 && $i < 4,
        )));
        sort($indexes);

        return $indexes;
    }
}
