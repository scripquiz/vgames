<?php

namespace App\Filament\Resources\Quizzes\Schemas;

use App\Games\QuizMarker;
use App\Games\QuizValidator;
use App\Models\QuizQuestion;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class QuizForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()
                ->columnSpanFull()
                ->columns()
                ->schema([
                    TextInput::make('code')
                        ->required()
                        ->maxLength(12)
                        ->unique(ignoreRecord: true)
                        ->regex('/^(\d{6}(-\d)?|legacy-\d{2})$/')
                        ->helperText('yymmdd, with -2 or -3 for extra quizzes on the same day. Imported quizzes keep their legacy-NN code.'),
                    TextInput::make('title')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('subject')
                        ->maxLength(60)
                        ->helperText('Optional. Shown in brackets after the game name, for example "Tamil Quiz (Bible)".'),
                    Toggle::make('active')
                        ->helperText('A quiz can only be activated with exactly 10 valid questions. It is switched back off on save if it is not ready.'),
                ]),

            Section::make('Questions')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('questions')
                        ->relationship(modifyQueryUsing: fn ($query) => $query->orderBy('position'))
                        ->hiddenLabel()
                        ->columns(2)
                        ->defaultItems(0)
                        ->maxItems(10)
                        ->orderColumn('position')
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                        ->addActionLabel('Add question')
                        ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => self::toFormData($data))
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::toRecordData($data))
                        ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::toRecordData($data))
                        ->schema(self::questionFields()),
                ]),
        ]);
    }

    /**
     * @return list<mixed>
     */
    private static function questionFields(): array
    {
        $isType = fn (string ...$types): Closure => fn (Get $get): bool => in_array($get('type'), $types, true);

        return [
            Select::make('type')
                ->options(QuizQuestion::TYPES)
                ->default(QuizQuestion::SINGLE)
                ->required()
                ->live(),
            TextInput::make('time_limit')
                ->numeric()
                ->minValue(5)
                ->maxValue(300)
                ->suffix('seconds')
                ->helperText('Leave empty for the default of 30 seconds.'),
            Textarea::make('question')
                ->required()
                ->rows(2)
                ->columnSpanFull(),

            Repeater::make('options')
                ->simple(TextInput::make('option')->required()->live(onBlur: true))
                ->minItems(2)
                ->maxItems(8)
                ->addActionLabel('Add option')
                ->live()
                ->visible($isType(QuizQuestion::SINGLE, QuizQuestion::MULTI))
                ->columnSpanFull(),

            Toggle::make('answer_tf')
                ->label('The statement is true')
                ->visible($isType(QuizQuestion::TRUE_FALSE)),
            Select::make('answer_single')
                ->label('Correct option')
                ->options(fn (Get $get): array => self::optionChoices($get))
                ->visible($isType(QuizQuestion::SINGLE)),
            CheckboxList::make('answer_multi')
                ->label('Correct options')
                ->options(fn (Get $get): array => self::optionChoices($get))
                ->visible($isType(QuizQuestion::MULTI)),
            TextInput::make('answer_number')
                ->label('Correct number')
                ->integer()
                ->minValue(0)
                ->maxValue(QuizValidator::NUMBER_MAX)
                ->visible($isType(QuizQuestion::NUMBER)),

            TextInput::make('points_weight')
                ->numeric()
                ->minValue(0.5)
                ->maxValue(5)
                ->step(0.5)
                ->default(1)
                ->required()
                ->helperText('1 = 50 points. True or false is usually 0.5.'),
            TextInput::make('reference')
                ->maxLength(255)
                ->helperText('For example a Bible verse. Shown with the answer sheet.'),
            Textarea::make('explanation')
                ->rows(2)
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function optionChoices(Get $get): array
    {
        return collect(array_values($get('options') ?? []))
            ->mapWithKeys(fn (mixed $text, int $index): array => [$index => ($index + 1).'. '.(is_string($text) && $text !== '' ? $text : '…')])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toFormData(array $data): array
    {
        $answer = $data['answer'] ?? null;

        match ($data['type'] ?? null) {
            QuizQuestion::TRUE_FALSE => $data['answer_tf'] = (bool) $answer,
            QuizQuestion::SINGLE => $data['answer_single'] = $answer,
            QuizQuestion::MULTI => $data['answer_multi'] = is_array($answer) ? $answer : [],
            QuizQuestion::NUMBER => $data['answer_number'] = $answer,
            default => null,
        };

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function toRecordData(array $data): array
    {
        $type = $data['type'] ?? null;
        $hasOptions = in_array($type, [QuizQuestion::SINGLE, QuizQuestion::MULTI], true);

        $data['answer'] = match ($type) {
            QuizQuestion::TRUE_FALSE => (bool) ($data['answer_tf'] ?? false),
            QuizQuestion::SINGLE => isset($data['answer_single']) ? (int) $data['answer_single'] : null,
            QuizQuestion::MULTI => collect($data['answer_multi'] ?? [])->map(fn (mixed $index): int => (int) $index)->unique()->sort()->values()->all(),
            QuizQuestion::NUMBER => QuizMarker::wholeNumber($data['answer_number'] ?? null),
            default => null,
        };
        $data['options'] = $hasOptions ? array_values($data['options'] ?? []) : null;
        $data['time_limit'] = ($data['time_limit'] ?? '') === '' ? null : (int) $data['time_limit'];

        unset($data['answer_tf'], $data['answer_single'], $data['answer_multi'], $data['answer_number']);

        return $data;
    }
}
