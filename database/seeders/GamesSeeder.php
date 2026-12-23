<?php

namespace Database\Seeders;

use App\Enums\PracticeAvailability;
use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use App\Games\Verifiers\BookOrderVerifier;
use App\Games\Verifiers\BookSwipeVerifier;
use App\Games\Verifiers\BookTapVerifier;
use App\Games\Verifiers\FlipAndPairVerifier;
use App\Games\Verifiers\NameSearchVerifier;
use App\Games\Verifiers\SlidePuzzleVerifier;
use App\Games\Verifiers\TamilQuizVerifier;
use App\Games\Verifiers\WordleVerifier;
use App\Games\Verifiers\WordSearchVerifier;
use App\Models\Game;
use Illuminate\Database\Seeder;

/**
 * Registers the games that ship with the site. Safe to re-run: existing rows
 * are matched by slug, and admin edits to other games are left alone.
 */
class GamesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::definitions() as $slug => $attributes) {
            Game::updateOrCreate(['slug' => $slug], $attributes);
        }
    }

    /**
     * Creates only the shipped games that are missing, leaving existing games
     * (and any admin edits to them) untouched.
     *
     * @return list<string> Names of the games that were created.
     */
    public static function createMissing(): array
    {
        $created = [];

        foreach (self::definitions() as $slug => $attributes) {
            $game = Game::firstOrCreate(['slug' => $slug], $attributes);

            if ($game->wasRecentlyCreated) {
                $created[] = $game->name;
            }
        }

        return $created;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'word-search' => [
                'name' => 'Word Search',
                'description' => 'Find every hidden word in the grid before the clock runs out. Words run in any direction, including backwards and diagonally.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'config' => ['time_limit' => 300],
                'verifier' => WordSearchVerifier::class,
            ],
            'name-search' => [
                'name' => 'Name Search',
                'description' => 'Find JESUS, CHRIST and eight more Bible names hidden in the grid. Longer names score more, and finding them all earns a point for every second left.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'config' => ['time_limit' => 300],
                'verifier' => NameSearchVerifier::class,
            ],
            'book-swipe' => [
                'name' => 'Book Swipe',
                'description' => 'Swipe each Bible book left for the Old Testament or right for the New. Build a streak for bonus points, but a wrong swipe or a missed book costs you.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'practice_availability' => PracticeAvailability::Off,
                'config' => ['time_limit' => 180],
                'verifier' => BookSwipeVerifier::class,
            ],
            'book-tap' => [
                'name' => 'Book Tap',
                'description' => 'Books of the Bible drift onto the screen. Tap only the testament shown in the banner, which changes every 30 seconds. Build a streak, but a wrong tap or a missed book costs you.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'practice_availability' => PracticeAvailability::Off,
                'config' => ['time_limit' => 180],
                'verifier' => BookTapVerifier::class,
            ],
            'book-order' => [
                'name' => 'Book Order (Tamil)',
                'description' => 'Four books of the Bible appear in a jumbled list, in Tamil. Drag them into Bible order before the 30 seconds run out. Ten rounds, and faster correct answers earn more.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'practice_availability' => PracticeAvailability::Off,
                'config' => ['time_limit' => 30, 'language' => 'ta'],
                'verifier' => BookOrderVerifier::class,
            ],
            'book-order-english' => [
                'name' => 'Book Order (English)',
                'description' => 'Four books of the Bible appear in a jumbled list, in English. Drag them into Bible order before the 30 seconds run out. Ten rounds, and faster correct answers earn more.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'practice_availability' => PracticeAvailability::Off,
                'config' => ['time_limit' => 30, 'language' => 'en'],
                'verifier' => BookOrderVerifier::class,
            ],
            'tamil-quiz' => [
                'name' => 'Tamil Quiz (Bible)',
                'description' => 'Ten questions in Tamil: true or false, pick one, pick all that apply, or type a number. Faster correct answers earn a bonus.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 20,
                'practice_availability' => PracticeAvailability::Off,
                'config' => [],
                'verifier' => TamilQuizVerifier::class,
            ],
            'quiz-clash' => [
                'name' => 'Quiz Clash',
                'description' => 'A live quiz for up to 100 players. Five questions, answered at the same moment. Faster correct answers score more.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'practice_availability' => PracticeAvailability::Off,
                'config' => [],
                'verifier' => null,
            ],
            'flip-and-pair' => [
                'name' => 'Flip and Pair',
                'description' => 'Flip the cards and match all twelve pairs of disciples. Chain matches for a combo bonus, and hunt for the hidden golden pair whose bonus grows the earlier you find it and the longer your streak.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'config' => ['time_limit' => 300],
                'verifier' => FlipAndPairVerifier::class,
            ],
            'slide-puzzle' => [
                'name' => 'Bible Slide',
                'description' => 'Slide the tiles to rebuild three Bible pictures, from Noah\'s Ark to the calmed storm, against one clock. Fewer moves score more, and each finished picture reveals its verse.',
                'active' => true,
                'sort_direction' => SortDirection::Desc,
                'score_rule' => ScoreRule::Best,
                'attempts_per_round' => 1,
                'config' => ['time_limit' => 300],
                'verifier' => SlidePuzzleVerifier::class,
            ],
            'wordle' => [
                'name' => 'Bible Wordle',
                'description' => 'Guess the five-letter Bible word in six tries. Coloured tiles show which letters are right. There is no score: the earliest solve tops the board, and the verse is revealed at the end.',
                'active' => true,
                'sort_direction' => SortDirection::Asc,
                'score_rule' => ScoreRule::First,
                'attempts_per_round' => 1,
                'config' => ['ranking' => 'first_solve'],
                'verifier' => WordleVerifier::class,
            ],
        ];
    }
}
