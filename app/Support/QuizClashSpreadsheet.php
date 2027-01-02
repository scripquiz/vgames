<?php

namespace App\Support;

use App\Enums\QuizClashQuestionType;
use App\Filament\Resources\QuizClashSessions\Schemas\QuizClashSessionForm;
use App\Models\QuizClashQuestion;
use App\Models\QuizClashSession;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Throwable;

/**
 * Reads and writes the Quiz Clash question spreadsheet (.xlsx or .csv).
 * Parsing never touches the database: it returns form-shaped data or errors.
 */
class QuizClashSpreadsheet
{
    public const COLUMNS = ['title', 'question', 'option_1', 'option_2', 'option_3', 'option_4', 'correct', 'explanation', 'type'];

    /**
     * @return array{title: ?string, questions: list<array<string, mixed>>, errors: list<string>}
     */
    public static function parse(string $path, string $extension): array
    {
        $result = ['title' => null, 'questions' => [], 'errors' => []];

        try {
            $rows = self::readRows($path, strtolower($extension));
        } catch (Throwable) {
            $result['errors'][] = 'The file could not be read. Upload a valid .xlsx or .csv file.';

            return $result;
        }

        $header = array_shift($rows);
        $header = array_map(fn (string $cell): string => strtolower(trim(ltrim($cell, "\xEF\xBB\xBF"))), $header ?? []);

        $missing = array_diff(['question', 'option_1', 'option_2', 'option_3', 'option_4', 'correct'], $header);

        if ($missing !== []) {
            $result['errors'][] = 'Missing column(s): '.implode(', ', $missing).'.';

            return $result;
        }

        $questions = [];

        foreach ($rows as $index => $cells) {
            if (collect($cells)->every(fn (string $cell): bool => trim($cell) === '')) {
                continue;
            }

            $line = $index + 2;
            $row = [];

            foreach ($header as $position => $name) {
                $row[$name] = trim($cells[$position] ?? '');
            }

            if ($result['title'] === null && ($row['title'] ?? '') !== '') {
                $result['title'] = mb_substr($row['title'], 0, 255);
            }

            $type = self::typeFrom($row['type'] ?? '');

            if ($type === null) {
                $result['errors'][] = "Row {$line}: type must be blank (multiple choice), true_false, order, pick_all or match.";

                continue;
            }

            if ($type === QuizClashQuestionType::TrueFalse) {
                $row['option_1'] = $row['option_1'] !== '' ? $row['option_1'] : 'True';
                $row['option_2'] = $row['option_2'] !== '' ? $row['option_2'] : 'False';
            }

            $rowErrors = self::validateRow($row, $line, $type);

            if ($rowErrors !== []) {
                array_push($result['errors'], ...$rowErrors);

                continue;
            }

            $pairs = $type === QuizClashQuestionType::MatchPairs
                ? array_map(fn (int $n): array => self::splitPair($row["option_{$n}"]), range(1, QuizClashQuestionType::MATCH_PAIRS))
                : null;
            $hasFour = $type !== QuizClashQuestionType::TrueFalse;

            $questions[] = [
                'type' => $type->value,
                'question' => $row['question'],
                'option_1' => $pairs[0][0] ?? $row['option_1'],
                'option_2' => $pairs[1][0] ?? $row['option_2'],
                'option_3' => $pairs[2][0] ?? ($hasFour ? $row['option_3'] : null),
                'option_4' => $pairs[3][0] ?? ($hasFour ? $row['option_4'] : null),
                'match_1' => $pairs[0][1] ?? null,
                'match_2' => $pairs[1][1] ?? null,
                'match_3' => $pairs[2][1] ?? null,
                'match_4' => $pairs[3][1] ?? null,
                'correct' => self::ignoresCorrect($type) ? 0 : (self::correctIndexes($row['correct'])[0] ?? 0),
                'correct_set' => $type === QuizClashQuestionType::PickAll ? array_map('strval', self::correctIndexes($row['correct'])) : null,
                'explanation' => ($row['explanation'] ?? '') !== '' ? $row['explanation'] : null,
            ];
        }

        $min = QuizClashSession::MIN_QUESTIONS;
        $max = QuizClashSession::MAX_QUESTIONS;

        if ($result['errors'] === [] && (count($questions) < $min || count($questions) > $max)) {
            $result['errors'][] = "The file must contain {$min} to {$max} questions (found ".count($questions).').';
        }

        $result['questions'] = $result['errors'] === [] ? $questions : [];

        return $result;
    }

    /**
     * Replaces the questions of a session. Returns errors, empty on success.
     *
     * @return list<string>
     */
    public static function import(QuizClashSession $session, string $path, string $extension): array
    {
        $parsed = self::parse($path, $extension);

        if ($parsed['errors'] !== []) {
            return $parsed['errors'];
        }

        $session->getConnection()->transaction(function () use ($session, $parsed): void {
            if ($parsed['title'] !== null) {
                $session->update(['title' => $parsed['title']]);
            }

            $session->questions()->delete();

            foreach ($parsed['questions'] as $index => $question) {
                $session->questions()->create([
                    'position' => $index + 1,
                    ...QuizClashSessionForm::toRecordData($question),
                ]);
            }
        });

        return [];
    }

    /**
     * True when questions can no longer be replaced safely.
     */
    public static function isLocked(QuizClashSession $session): bool
    {
        return $session->starts_at->lte(now())
            || $session->players()->exists()
            || $session->answers()->exists();
    }

    public static function template(): string
    {
        $samples = [
            ['Who built the ark?', 'Moses', 'Noah', 'Abraham', 'David', 2, 'Genesis 6'],
            ['Which is the first book of the Bible?', 'Exodus', 'Psalms', 'Genesis', 'Matthew', 3, null],
            ['Which of these are Gospels?', 'Matthew', 'Acts', 'John', 'Romans', '1,3', 'Pick all: list every correct option, e.g. 1,3.', 'pick_all'],
            ['Who was swallowed by a great fish?', 'Jonah', 'Elijah', 'Peter', 'Paul', 1, null],
            ['Who defeated Goliath?', 'Saul', 'Samson', 'David', 'Joshua', 3, '1 Samuel 17'],
        ];

        $samples[3] = ['Jonah was swallowed by a great fish.', 'True', 'False', null, null, 1, 'Jonah 1:17', 'true_false'];
        $samples[4] = ['Put these in Bible order (first to last).', 'Genesis', 'Exodus', 'Leviticus', 'Numbers', null, 'Enter items in the correct order; correct is ignored.', 'order'];
        $samples[5] = ['Match each person with what they did.', 'Noah = Built the ark', 'David = Defeated Goliath', 'Moses = Parted the Red Sea', 'Solomon = Built the temple', null, 'Type each pair as left = right; correct is ignored.', 'match'];

        return self::write(collect($samples)->map(
            fn (array $sample, int $i): array => [$i === 0 ? 'Sunday Bible Clash' : null, ...$sample],
        )->all());
    }

    /**
     * Writes a session's questions in the import layout, so the file can be imported again.
     */
    public static function export(QuizClashSession $session): string
    {
        return self::write($session->questions()->get()->values()->map(fn (QuizClashQuestion $question, int $i): array => [
            $i === 0 ? $session->title : null,
            $question->question,
            ...array_pad(self::optionCells($question), 4, null),
            match ($question->type) {
                QuizClashQuestionType::Order, QuizClashQuestionType::MatchPairs => null,
                QuizClashQuestionType::PickAll => implode(',', array_map(fn (int $i): int => $i + 1, $question->correctSet())),
                default => $question->correct_index + 1,
            },
            $question->explanation,
            $question->type === QuizClashQuestionType::Choice ? null : $question->type->value,
        ])->all());
    }

    /**
     * The option cells of a question; a match question has one "left = right" pair per cell.
     *
     * @return list<string>
     */
    private static function optionCells(QuizClashQuestion $question): array
    {
        $options = array_values($question->options ?? []);

        if ($question->type !== QuizClashQuestionType::MatchPairs) {
            return $options;
        }

        return array_map(fn (string $left, ?string $right): string => "{$left} = {$right}", $options, array_values($question->matches ?? []));
    }

    /**
     * Splits a match cell on its first "=" into the left and right sides.
     *
     * @return array{string, string}
     */
    private static function splitPair(string $cell): array
    {
        $sides = array_map('trim', explode('=', $cell, 2));

        return [$sides[0], $sides[1] ?? ''];
    }

    /**
     * Order and match rows carry their answer in the option cells, so "correct" is not read.
     */
    private static function ignoresCorrect(QuizClashQuestionType $type): bool
    {
        return in_array($type, [QuizClashQuestionType::Order, QuizClashQuestionType::MatchPairs], true);
    }

    /**
     * @param  list<list<string|int|null>>  $rows
     */
    private static function write(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'qc');
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Questions');
        $writer->addRow(Row::fromValues(self::COLUMNS));

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->close();
        $contents = file_get_contents($path);
        @unlink($path);

        return $contents;
    }

    /**
     * Accepts 1-4 (or "option 2"), or a list such as "1,3" for pick-all, and returns the sorted 0-based indexes.
     *
     * @return list<int>
     */
    private static function correctIndexes(string $value): array
    {
        preg_match_all('/\d/', $value, $matches);
        $indexes = array_values(array_unique(array_map(fn (string $n): int => (int) $n - 1, $matches[0])));
        sort($indexes);

        return $indexes;
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    private static function validateRow(array $row, int $line, QuizClashQuestionType $type): array
    {
        $errors = [];

        if (($row['question'] ?? '') === '') {
            $errors[] = "Row {$line}: question is empty.";
        }

        $count = $type->optionCount();
        $word = match ($type) {
            QuizClashQuestionType::Order => 'item',
            QuizClashQuestionType::MatchPairs => 'pair',
            default => 'option',
        };
        $isMatch = $type === QuizClashQuestionType::MatchPairs;

        foreach (range(1, $count) as $number) {
            if (($row["option_{$number}"] ?? '') === '') {
                $errors[] = "Row {$line}: option_{$number} is empty ({$type->label()} needs {$count} {$word}s).";
            } elseif ($isMatch) {
                array_push($errors, ...self::validatePair($row["option_{$number}"], $line, $number));
            } elseif (mb_strlen($row["option_{$number}"]) > 255) {
                $errors[] = "Row {$line}: option_{$number} is longer than 255 characters.";
            }
        }

        if ($isMatch && $errors === []) {
            $pairs = array_map(fn (int $n): array => self::splitPair($row["option_{$n}"]), range(1, $count));

            foreach (['left', 'right'] as $side => $name) {
                if (count(array_unique(array_map('mb_strtolower', array_column($pairs, $side)))) < $count) {
                    $errors[] = "Row {$line}: every {$name} side of a match must be different.";
                }
            }
        }

        if ($type === QuizClashQuestionType::PickAll) {
            $list = preg_replace('/option\s*/i', '', $row['correct'] ?? '') ?? '';
            preg_match_all('/\d+/', $list, $numbers);

            if (! preg_match('/^\s*[1-4](\s*[,;.\/\s]\s*[1-4])*\s*$/', $list)
                || count($numbers[0]) !== count(array_unique($numbers[0]))) {
                $errors[] = "Row {$line}: correct must list 1 to 4 different options, e.g. 1,3.";
            }
        } elseif (! self::ignoresCorrect($type)
            && ! preg_match('/^[1-'.$count.']$/', preg_replace('/^option\s*/i', '', $row['correct'] ?? '') ?? '')) {
            $errors[] = "Row {$line}: correct must be 1 to {$count}.";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function validatePair(string $cell, int $line, int $number): array
    {
        [$left, $right] = self::splitPair($cell);

        if ($left === '' || $right === '') {
            return ["Row {$line}: option_{$number} must be a pair typed as left = right."];
        }

        if (mb_strlen($left) > 255 || mb_strlen($right) > 255) {
            return ["Row {$line}: option_{$number} has a side longer than 255 characters."];
        }

        return [];
    }

    /**
     * Reads the optional type cell: blank is multiple choice. Null when it is not recognised.
     */
    private static function typeFrom(string $value): ?QuizClashQuestionType
    {
        return match (preg_replace('/[^a-z]/', '', strtolower($value))) {
            '', 'choice', 'multiplechoice', 'mcq' => QuizClashQuestionType::Choice,
            'truefalse', 'tf' => QuizClashQuestionType::TrueFalse,
            'order', 'putinorder', 'sequence' => QuizClashQuestionType::Order,
            'pickall', 'selectall', 'multi', 'multiple', 'pickallthatapply', 'selectallthatapply' => QuizClashQuestionType::PickAll,
            'match', 'matching', 'matchpairs', 'matchthepairs' => QuizClashQuestionType::MatchPairs,
            default => null,
        };
    }

    /**
     * @return list<list<string>>
     */
    private static function readRows(string $path, string $extension): array
    {
        if ($extension === 'csv') {
            $options = new CsvOptions;
            $options->FIELD_DELIMITER = self::detectDelimiter($path);
            $reader = new CsvReader($options);
        } else {
            $reader = new XlsxReader;
        }

        return self::collect($reader, $path);
    }

    /**
     * @return list<list<string>>
     */
    private static function collect(ReaderInterface $reader, string $path): array
    {
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($cell): string => (string) ($cell ?? ''), $row->toArray());
            }

            break;
        }

        $reader->close();

        return $rows;
    }

    private static function detectDelimiter(string $path): string
    {
        $first = (string) strtok((string) file_get_contents($path), "\n");

        return collect([',', ';', "\t"])->sortByDesc(fn (string $d): int => substr_count($first, $d))->first();
    }
}
