<?php

namespace App\Support;

use App\Games\QuizValidator;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Support\Facades\DB;

/**
 * Reads and writes a quiz's questions as a spreadsheet-friendly CSV: one row per
 * question, in play order. Answers use 1-based option numbers so they match what
 * an editor sees in the sheet.
 */
class QuizCsv
{
    public const MAX_OPTIONS = 8;

    /**
     * @return list<string>
     */
    public static function columns(): array
    {
        return [
            'type',
            'question',
            ...array_map(fn (int $n): string => 'option_'.$n, range(1, self::MAX_OPTIONS)),
            'answer',
            'points_weight',
            'time_limit',
            'reference',
            'explanation',
            'title',
        ];
    }

    /**
     * The quiz's questions as CSV text (UTF-8 with a BOM so Excel shows Tamil correctly).
     * A quiz without questions gets a worked example of each type.
     */
    public static function export(Quiz $quiz): string
    {
        $questions = $quiz->questions()->orderBy('position')->get();
        $rows = $questions->isEmpty()
            ? self::sampleRows()
            : $questions->map(fn (QuizQuestion $question): array => self::rowFor($question))->all();

        $out = fopen('php://temp', 'w+');
        fputcsv($out, self::columns());
        foreach (array_values($rows) as $index => $row) {
            fputcsv($out, [...$row, $index === 0 ? $quiz->title : '']);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF".$csv;
    }

    /**
     * Validates CSV text without touching the database.
     *
     * @return array{rows: list<array<string, mixed>>, title: ?string, errors: list<string>}
     */
    public static function parse(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        if ($csv !== '' && ! mb_check_encoding($csv, 'UTF-8')) {
            return ['rows' => [], 'title' => null, 'errors' => ['The file is not UTF-8. In Excel use "CSV UTF-8" when saving.']];
        }

        $lines = preg_split('/\R/', $csv, 2) ?: [''];
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv);
        rewind($stream);

        $header = fgetcsv($stream, null, $delimiter, '"', '');
        $header = is_array($header) ? array_map(fn ($name): string => strtolower(trim((string) $name)), $header) : [];

        $missing = array_diff(['type', 'question', 'answer'], $header);
        if ($missing !== []) {
            fclose($stream);

            return ['rows' => [], 'title' => null, 'errors' => ['The first row must be the column names. Missing: '.implode(', ', $missing).'.']];
        }

        $rows = [];
        $errors = [];
        $title = null;
        $line = 1;

        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map(fn ($cell): string => trim((string) $cell), $cells)) === '') {
                continue;
            }

            $data = [];
            foreach ($header as $index => $name) {
                $data[$name] = trim((string) ($cells[$index] ?? ''));
            }

            if ($title === null && ($data['title'] ?? '') !== '') {
                $title = $data['title'];
                if (mb_strlen($title) > 255) {
                    $errors[] = 'Row '.$line.': title must be 255 characters or fewer.';
                }
            }

            $label = 'Row '.$line;
            [$row, $rowErrors] = self::buildRow($data);
            foreach ($rowErrors as $message) {
                $errors[] = $label.': '.$message;
            }
            $rows[] = $row;
        }
        fclose($stream);

        if (count($rows) !== Quiz::QUESTION_COUNT) {
            array_unshift($errors, 'A quiz needs exactly '.Quiz::QUESTION_COUNT.' questions (the file has '.count($rows).').');
        }

        return ['rows' => $rows, 'title' => $title, 'errors' => $errors];
    }

    /**
     * Replaces all of a quiz's questions with the CSV's, and its title when the file has one. Nothing changes if it has any error.
     *
     * @return list<string> the problems found; empty when the import went through
     */
    public static function import(Quiz $quiz, string $csv): array
    {
        $parsed = self::parse($csv);
        if ($parsed['errors'] !== []) {
            return $parsed['errors'];
        }

        DB::transaction(function () use ($quiz, $parsed): void {
            if ($parsed['title'] !== null) {
                $quiz->update(['title' => $parsed['title']]);
            }
            $quiz->questions()->delete();
            foreach ($parsed['rows'] as $index => $row) {
                $quiz->questions()->create([...$row, 'position' => $index + 1]);
            }
        });

        return [];
    }

    /**
     * @param  array<string, string>  $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function buildRow(array $data): array
    {
        $errors = [];
        $type = strtolower($data['type'] ?? '');
        $hasOptions = in_array($type, [QuizQuestion::SINGLE, QuizQuestion::MULTI], true);

        $options = [];
        for ($n = 1; $n <= self::MAX_OPTIONS; $n++) {
            $options[] = $data['option_'.$n] ?? '';
        }
        while ($options !== [] && end($options) === '') {
            array_pop($options);
        }

        $answer = null;
        $raw = $data['answer'] ?? '';
        switch ($type) {
            case QuizQuestion::TRUE_FALSE:
                $answer = match (strtolower($raw)) {
                    'true', 't', 'yes', 'y', '1' => true,
                    'false', 'f', 'no', 'n', '0' => false,
                    default => null,
                };
                break;
            case QuizQuestion::SINGLE:
                $answer = preg_match('/^\d+$/', $raw) ? (int) $raw - 1 : null;
                break;
            case QuizQuestion::MULTI:
                $parts = preg_split('/[\s,;|]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $answer = $parts !== [] && collect($parts)->every(fn (string $part): bool => (bool) preg_match('/^\d+$/', $part))
                    ? collect($parts)->map(fn (string $part): int => (int) $part - 1)->sort()->values()->all()
                    : null;
                break;
            case QuizQuestion::NUMBER:
                $answer = preg_match('/^\d{1,7}$/', $raw) ? (int) $raw : null;
                break;
        }

        foreach (QuizValidator::check($type, $data['question'] ?? '', $hasOptions ? $options : null, $answer) as $message) {
            $errors[] = $message;
        }

        $weight = ($data['points_weight'] ?? '') === ''
            ? ($type === QuizQuestion::TRUE_FALSE ? 0.5 : 1.0)
            : (is_numeric($data['points_weight']) ? (float) $data['points_weight'] : null);
        if ($weight === null || $weight < 0.5 || $weight > 5 || fmod($weight * 2, 1.0) !== 0.0) {
            $errors[] = 'points_weight must be 0.5 to 5 in steps of 0.5.';
            $weight = 1.0;
        }

        $time = null;
        if (($data['time_limit'] ?? '') !== '') {
            if (preg_match('/^\d+$/', $data['time_limit']) && (int) $data['time_limit'] >= 5 && (int) $data['time_limit'] <= 300) {
                $time = (int) $data['time_limit'];
            } else {
                $errors[] = 'time_limit must be a whole number of seconds from 5 to 300.';
            }
        }

        return [[
            'type' => $type,
            'question' => $data['question'] ?? '',
            'options' => $hasOptions ? $options : null,
            'answer' => $answer,
            'points_weight' => $weight,
            'time_limit' => $time,
            'reference' => ($data['reference'] ?? '') === '' ? null : mb_substr($data['reference'], 0, 255),
            'explanation' => ($data['explanation'] ?? '') === '' ? null : $data['explanation'],
        ], $errors];
    }

    /**
     * @return list<string>
     */
    private static function rowFor(QuizQuestion $question): array
    {
        $options = array_pad(array_values($question->options ?? []), self::MAX_OPTIONS, '');
        $answer = match ($question->type) {
            QuizQuestion::TRUE_FALSE => $question->answer === true ? 'true' : 'false',
            QuizQuestion::SINGLE => is_int($question->answer) ? (string) ($question->answer + 1) : '',
            QuizQuestion::MULTI => collect($question->answer ?? [])->map(fn (int $index): int => $index + 1)->implode(','),
            default => (string) ($question->answer ?? ''),
        };

        return [
            (string) $question->type,
            (string) $question->question,
            ...array_slice($options, 0, self::MAX_OPTIONS),
            $answer,
            rtrim(rtrim(number_format((float) $question->points_weight, 1, '.', ''), '0'), '.'),
            $question->time_limit === null ? '' : (string) $question->time_limit,
            (string) ($question->reference ?? ''),
            (string) ($question->explanation ?? ''),
        ];
    }

    /**
     * @return list<list<string>>
     */
    private static function sampleRows(): array
    {
        $row = fn (string $type, string $question, array $options, string $answer, string $weight = '', string $time = ''): array => [
            $type, $question, ...array_slice(array_pad($options, self::MAX_OPTIONS, ''), 0, self::MAX_OPTIONS),
            $answer, $weight, $time, '', '',
        ];

        return [
            $row('tf', 'Example true/false question (answer: true or false)', [], 'true'),
            $row('single', 'Example single choice (answer: the number of the correct option)', ['Option A', 'Option B', 'Option C', 'Option D'], '2'),
            $row('multi', 'Example multiple choice (answer: numbers separated by commas)', ['Option A', 'Option B', 'Option C', 'Option D'], '1,3'),
            $row('number', 'Example number question (answer: whole number 0 to 9999999)', [], '12', '', '45'),
            ...array_fill(0, Quiz::QUESTION_COUNT - 4, $row('single', 'Another question', ['Option A', 'Option B'], '1')),
        ];
    }
}
