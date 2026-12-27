<?php

namespace App\Support;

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
    public const COLUMNS = ['title', 'question', 'option_1', 'option_2', 'option_3', 'option_4', 'correct', 'explanation'];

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

            $rowErrors = self::validateRow($row, $line);

            if ($rowErrors !== []) {
                array_push($result['errors'], ...$rowErrors);

                continue;
            }

            $questions[] = [
                'question' => $row['question'],
                'option_1' => $row['option_1'],
                'option_2' => $row['option_2'],
                'option_3' => $row['option_3'],
                'option_4' => $row['option_4'],
                'correct' => self::correctIndex($row['correct']),
                'explanation' => ($row['explanation'] ?? '') !== '' ? $row['explanation'] : null,
            ];
        }

        $expected = QuizClashSession::QUESTION_COUNT;

        if ($result['errors'] === [] && count($questions) !== $expected) {
            $result['errors'][] = "The file must contain exactly {$expected} questions (found ".count($questions).').';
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
                    'question' => $question['question'],
                    'options' => [$question['option_1'], $question['option_2'], $question['option_3'], $question['option_4']],
                    'correct_index' => $question['correct'],
                    'explanation' => $question['explanation'],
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
            ['How many disciples did Jesus choose?', '10', '12', '7', '40', 2, null],
            ['Who was swallowed by a great fish?', 'Jonah', 'Elijah', 'Peter', 'Paul', 1, null],
            ['Who defeated Goliath?', 'Saul', 'Samson', 'David', 'Joshua', 3, '1 Samuel 17'],
        ];

        return self::write(collect($samples)->map(
            fn (array $sample, int $i): array => [$i === 0 ? 'Sunday Bible Clash' : null, ...$sample],
        )->all());
    }

    /**
     * Writes a session's questions in the import layout, so the file can be imported again.
     */
    public static function export(QuizClashSession $session): string
    {
        return self::write($session->questions()->get()->values()->map(fn ($question, int $i): array => [
            $i === 0 ? $session->title : null,
            $question->question,
            ...array_pad(array_values($question->options ?? []), 4, null),
            $question->correct_index + 1,
            $question->explanation,
        ])->all());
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
     * Accepts 1-4 (or "option 2", "B") and returns the 0-based index.
     */
    private static function correctIndex(string $value): int
    {
        return (int) preg_replace('/\D/', '', $value) - 1;
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    private static function validateRow(array $row, int $line): array
    {
        $errors = [];

        if (($row['question'] ?? '') === '') {
            $errors[] = "Row {$line}: question is empty.";
        }

        foreach (range(1, 4) as $number) {
            if (($row["option_{$number}"] ?? '') === '') {
                $errors[] = "Row {$line}: option_{$number} is empty.";
            } elseif (mb_strlen($row["option_{$number}"]) > 255) {
                $errors[] = "Row {$line}: option_{$number} is longer than 255 characters.";
            }
        }

        if (! preg_match('/^[1-4]$/', preg_replace('/^option\s*/i', '', $row['correct'] ?? '') ?? '')) {
            $errors[] = "Row {$line}: correct must be 1 to 4.";
        }

        return $errors;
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
