<?php

namespace App\Games\Verifiers;

use App\Games\Contracts\Verifier;
use App\Games\VerificationResult;
use App\Models\Round;
use Illuminate\Support\Facades\Cache;

/**
 * Bible Wordle: one five-letter word per round, named by the round's puzzle id (RoundScheduler
 * cycles through every word before any repeats), or for a round without one picked from the
 * round seed (same RNG as resources/games/word-search/generator.js). The answer never leaves the server until the game
 * is over: each guess goes through guess(), which records it against the attempt and returns
 * only its colours. On submit the moves must be exactly the guesses checked here.
 *
 * The score is the number of guesses when solved, 0 when not. The leaderboard ranks solves by
 * the time they were submitted (config.ranking = first_solve), so the score only breaks ties.
 */
class WordleVerifier implements Verifier
{
    public const WORD_LENGTH = 5;

    public const MAX_GUESSES = 6;

    public const CORRECT = 'correct';

    public const PRESENT = 'present';

    public const ABSENT = 'absent';

    /** How long an attempt's checked guesses are kept: rounds last a day at most. */
    private const GUESS_TTL_SECONDS = 172800;

    private const MASK = 0xFFFFFFFF;

    private int $state = 0;

    /** @var array{words: list<string>, refs: array<string, string>}|null */
    private static ?array $data = null;

    public function verify(Round $round, int $score, int $durationMs, ?array $moves, ?string $layoutSeed = null, ?int $elapsedMs = null): VerificationResult
    {
        $moves ??= [];
        if ($moves === [] || count($moves) > self::MAX_GUESSES || ! array_is_list($moves)) {
            return VerificationResult::flag('Expected one to six guesses.');
        }
        foreach ($moves as $i => $move) {
            if (! is_string($move) || ! $this->isWord($move)) {
                return VerificationResult::flag('Guess '.($i + 1).' is not a word from the list.');
            }
        }

        if ($layoutSeed !== null && $this->checkedGuesses($layoutSeed) !== $moves) {
            return VerificationResult::flag('The guesses do not match the ones checked during play.');
        }

        $answer = $this->answerFor((string) $round->seed, $round->puzzle_id);
        $hit = array_search($answer, $moves, true);
        if ($hit !== false && $hit !== count($moves) - 1) {
            return VerificationResult::flag('Guesses carried on after the word was found.');
        }

        $points = $hit === false ? 0 : count($moves);
        if ($score !== $points) {
            return VerificationResult::flag("Claimed {$score} but the guesses give {$points}.");
        }

        return VerificationResult::verified($points);
    }

    /**
     * Check one guess for an attempt and record it. Returns null when the word is not on the
     * list (nothing is recorded), otherwise the colours, and the answer once the game is over.
     *
     * @return array{result: list<string>, guesses: int, solved: bool, over: bool, answer?: string, reference?: string}|null
     */
    public function guess(string $roundSeed, string $sessionSeed, string $word, ?int $puzzleId = null): ?array
    {
        $word = strtoupper($word);
        if (! $this->isWord($word)) {
            return null;
        }

        return Cache::lock($this->guessKey($sessionSeed).':lock', 5)->block(3, function () use ($roundSeed, $sessionSeed, $word, $puzzleId): array {
            $answer = $this->answerFor($roundSeed, $puzzleId);
            $guesses = $this->checkedGuesses($sessionSeed);
            if (count($guesses) >= self::MAX_GUESSES || in_array($answer, $guesses, true)) {
                return ['result' => [], 'guesses' => count($guesses), 'solved' => in_array($answer, $guesses, true), 'over' => true, 'answer' => $answer, 'reference' => $this->reference($answer)];
            }

            $guesses[] = $word;
            Cache::put($this->guessKey($sessionSeed), $guesses, self::GUESS_TTL_SECONDS);

            $solved = $word === $answer;
            $over = $solved || count($guesses) >= self::MAX_GUESSES;
            $state = ['result' => self::colours($word, $answer), 'guesses' => count($guesses), 'solved' => $solved, 'over' => $over];

            return $over ? $state + ['answer' => $answer, 'reference' => $this->reference($answer)] : $state;
        });
    }

    /** @return list<string> */
    public function checkedGuesses(string $sessionSeed): array
    {
        return Cache::get($this->guessKey($sessionSeed), []);
    }

    /**
     * Two passes, as in index.js: exact letters first, then the rest by how many of each letter
     * the answer still has unmatched.
     *
     * @return list<string>
     */
    public static function colours(string $guess, string $answer): array
    {
        $result = array_fill(0, self::WORD_LENGTH, self::ABSENT);
        $left = [];
        for ($i = 0; $i < self::WORD_LENGTH; $i++) {
            if ($guess[$i] === $answer[$i]) {
                $result[$i] = self::CORRECT;
            } else {
                $left[$answer[$i]] = ($left[$answer[$i]] ?? 0) + 1;
            }
        }
        for ($i = 0; $i < self::WORD_LENGTH; $i++) {
            if ($result[$i] !== self::CORRECT && ($left[$guess[$i]] ?? 0) > 0) {
                $result[$i] = self::PRESENT;
                $left[$guess[$i]]--;
            }
        }

        return $result;
    }

    /**
     * The round's word: the one its puzzle id names (set by RoundScheduler so words don't
     * repeat until all have been played), else the seeded pick for rounds made without one.
     */
    public function answerFor(string $seed, ?int $puzzleId = null): string
    {
        $words = self::data()['words'];
        if ($puzzleId !== null && isset($words[$puzzleId - 1])) {
            return $words[$puzzleId - 1];
        }

        $this->seedRng($seed.':word');

        return $words[$this->int(count($words))];
    }

    public function isWord(string $word): bool
    {
        return isset(self::data()['refs'][strtoupper($word)]);
    }

    public function reference(string $word): ?string
    {
        return self::data()['refs'][strtoupper($word)] ?? null;
    }

    /**
     * Every answer word, as its position in words.json counted from 1. Only add words to the
     * end of that list, so the ids of rounds already scheduled keep naming the same word.
     *
     * @return list<int>
     */
    public function livePuzzleIds(): array
    {
        return range(1, count(self::data()['words']));
    }

    /**
     * Every answer word with its verse, keyed by puzzle id, for the admin word picker.
     *
     * @return array<int, string>
     */
    public function wordOptions(): array
    {
        $options = [];
        foreach (self::data()['words'] as $index => $word) {
            $options[$index + 1] = $word.' · '.$this->reference($word);
        }

        return $options;
    }

    public function puzzleKey(string $seed, ?int $puzzleId = null): string
    {
        return $this->answerFor($seed, $puzzleId);
    }

    private function guessKey(string $sessionSeed): string
    {
        return 'wordle:guesses:'.$sessionSeed;
    }

    /** @return array{words: list<string>, refs: array<string, string>} */
    private static function data(): array
    {
        return self::$data ??= json_decode((string) file_get_contents(resource_path('games/wordle/words.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function seedRng(string $seed): void
    {
        $a = 0x811C9DC5;
        $units = unpack('v*', mb_convert_encoding($seed, 'UTF-16LE', 'UTF-8')) ?: [];
        foreach ($units as $unit) {
            $a = $this->imul($a ^ $unit, 0x01000193);
        }
        $this->state = $a;
    }

    private function nextU32(): int
    {
        $this->state = ($this->state + 0x6D2B79F5) & self::MASK;
        $t = $this->state;
        $t = $this->imul($t ^ ($t >> 15), $t | 1);
        $t = ($t ^ (($t + $this->imul($t ^ ($t >> 7), $t | 61)) & self::MASK)) & self::MASK;

        return ($t ^ ($t >> 14)) & self::MASK;
    }

    private function int(int $n): int
    {
        return ($this->nextU32() * $n) >> 32;
    }

    private function imul(int $a, int $b): int
    {
        $a &= self::MASK;
        $b &= self::MASK;

        return (($a * ($b & 0xFFFF)) + ((($a * ($b >> 16)) & 0xFFFF) << 16)) & self::MASK;
    }
}
