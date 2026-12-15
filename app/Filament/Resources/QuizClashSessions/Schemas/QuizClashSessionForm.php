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
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class QuizClashSessionForm
{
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
                        ->helperText('The lobby opens 5 minutes earlier. The game takes about 10 minutes.')
                        ->rule(fn (?QuizClashSession $record): Closure => self::noOverlap($record)),
                    TextInput::make('max_players')->numeric()->required()->default(100)->minValue(2)->maxValue(100),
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
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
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
                            TextInput::make('option_1')->label('Option 1')->required()->maxLength(255),
                            TextInput::make('option_2')->label('Option 2')->required()->maxLength(255),
                            TextInput::make('option_3')->label('Option 3')->required()->maxLength(255),
                            TextInput::make('option_4')->label('Option 4')->required()->maxLength(255),
                            Select::make('correct')
                                ->label('Correct option')
                                ->options([0 => 'Option 1', 1 => 'Option 2', 2 => 'Option 3', 3 => 'Option 4'])
                                ->required(),
                            Textarea::make('explanation')->rows(2)->helperText('Optional. Shown with the answer.'),
                        ]),
                ]),
        ]);
    }

    /**
     * A game occupies its lobby (5 min before) through its end plus a short linger.
     */
    private static function noOverlap(?QuizClashSession $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $start = Carbon::parse($value);
            $from = $start->copy()->subMinutes(QuizClashSession::LOBBY_MINUTES);
            $to = $start->copy()->addSeconds(QuizClashSession::QUESTION_COUNT * 120)->addMinutes(2);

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
