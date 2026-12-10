<?php

namespace App\Console\Commands;

use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('quiz:import-legacy {--path=tamil-quiz/index.php : Legacy page holding the questions object} {--dry-run : Parse and report without writing}')]
#[Description('Import the legacy day-by-day Tamil quiz questions into 10-question quizzes (two consecutive days each)')]
class ImportLegacyTamilQuiz extends Command
{
    private const TRUE_FALSE_PREFIX = 'சரியா? தவறா?';

    public function handle(): int
    {
        $source = base_path((string) $this->option('path'));

        if (! is_file($source)) {
            $this->error("File not found: {$source}");

            return self::FAILURE;
        }

        $days = $this->parseDays((string) file_get_contents($source));

        if ($days === []) {
            $this->error('No questions found.');

            return self::FAILURE;
        }

        $quizzes = $this->pairDays($days);
        $dryRun = (bool) $this->option('dry-run');

        foreach ($quizzes as $number => $quiz) {
            $code = sprintf('legacy-%02d', $number);
            $count = count($quiz['questions']);
            $this->line("{$code}  {$quiz['title']}  ({$count} questions)");
        }

        if ($dryRun) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($quizzes): void {
            foreach ($quizzes as $number => $data) {
                $quiz = Quiz::firstOrCreate(
                    ['code' => sprintf('legacy-%02d', $number)],
                    ['title' => $data['title'], 'active' => false],
                );

                if ($quiz->questions()->exists()) {
                    continue;
                }

                foreach ($data['questions'] as $index => $question) {
                    $quiz->questions()->create($question + ['position' => $index + 1]);
                }
            }
        });

        $this->info('Imported as inactive; review and activate in the admin.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function parseDays(string $contents): array
    {
        $days = [];
        $current = null;

        foreach (preg_split('/\R/u', $contents) as $line) {
            if (preg_match('/^\s*"(\d{2}-\d{2})"\s*:\s*\[/u', $line, $matches)) {
                $current = $matches[1];
                $days[$current] = [];

                continue;
            }

            if (preg_match('/^\s*\]/u', $line)) {
                $current = null;

                continue;
            }

            if ($current === null || ! str_contains($line, '"question"')) {
                continue;
            }

            $json = rtrim(trim($line), ',');
            $row = json_decode($json, true);

            if (! is_array($row) || ! isset($row['question'], $row['options'], $row['answer'])) {
                $this->warn("Skipped unparsable line in {$current}");

                continue;
            }

            $converted = $this->convert($row);

            if ($converted === null) {
                $this->warn("Answer not among options in {$current}: {$row['question']}");

                continue;
            }

            $days[$current][] = $converted;
        }

        return array_filter($days);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function convert(array $row): ?array
    {
        $options = array_values($row['options']);
        $index = array_search(trim($row['answer']), array_map('trim', $options), true);

        if ($index === false) {
            return null;
        }

        $isTrueFalse = str_starts_with($row['question'], self::TRUE_FALSE_PREFIX)
            && $options === ['சரி', 'தவறு'];

        if ($isTrueFalse) {
            return [
                'type' => QuizQuestion::TRUE_FALSE,
                'question' => trim(mb_substr($row['question'], mb_strlen(self::TRUE_FALSE_PREFIX))),
                'options' => null,
                'answer' => $index === 0,
                'points_weight' => 0.5,
            ];
        }

        return [
            'type' => QuizQuestion::SINGLE,
            'question' => $row['question'],
            'options' => $options,
            'answer' => $index,
            'points_weight' => 1,
        ];
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $days
     * @return array<int, array{title: string, questions: list<array<string, mixed>>}>
     */
    private function pairDays(array $days): array
    {
        ksort($days);
        $quizzes = [];

        foreach (array_chunk($days, 2, true) as $number => $chunk) {
            $keys = array_keys($chunk);
            $quizzes[$number + 1] = [
                'title' => count($keys) === 1 ? "Day {$keys[0]}" : "Days {$keys[0]} & {$keys[1]}",
                'questions' => array_merge(...array_values($chunk)),
            ];
        }

        return $quizzes;
    }
}
