<?php

use App\Games\Verifiers\BookOrderVerifier;
use App\Models\Game;
use App\Models\Round;
use Database\Seeders\GamesSeeder;

const BO_SEED = '0123456789abcdef';

function boRound(string $seed = BO_SEED): Round
{
    $game = Game::factory()->create(['verifier' => BookOrderVerifier::class, 'config' => ['time_limit' => 30]]);

    return Round::factory()->for($game)->create(['seed' => $seed]);
}

/**
 * One move per question, each taking 5 s: the first $correct are put in Bible order, the rest skipped.
 *
 * @return list<array{q: int, order: list<int>|null, t: int}>
 */
function boMoves(int $correct, string $seed = BO_SEED): array
{
    $moves = [];
    foreach ((new BookOrderVerifier)->questionSets($seed) as $q => $set) {
        $sorted = $set;
        sort($sorted);
        $moves[] = ['q' => $q, 'order' => $q < $correct ? $sorted : null, 't' => 5000];
    }

    return $moves;
}

it('builds the same ten jumbled sets of four distinct books for the same seed', function () {
    $verifier = new BookOrderVerifier;
    $sets = $verifier->questionSets(BO_SEED);

    expect($sets)->toHaveCount(BookOrderVerifier::QUESTION_COUNT)
        ->and($sets)->toBe($verifier->questionSets(BO_SEED))
        ->and($sets)->not->toBe($verifier->questionSets('fedcba9876543210'));

    foreach ($sets as $set) {
        $sorted = $set;
        sort($sorted);
        expect(array_unique($set))->toHaveCount(BookOrderVerifier::BOOKS_PER_QUESTION)
            ->and($set)->not->toBe($sorted)
            ->and(min($set))->toBeGreaterThanOrEqual(0)
            ->and(max($set))->toBeLessThan(BookOrderVerifier::BOOK_COUNT);
    }
});

it('scores 50 plus each whole second left for a correct order, and 0 otherwise', function () {
    expect(BookOrderVerifier::points([5, 2, 9, 1], [1, 2, 5, 9], 4500, 30000))->toBe(75)
        ->and(BookOrderVerifier::points([5, 2, 9, 1], [2, 1, 5, 9], 4500, 30000))->toBe(0)
        ->and(BookOrderVerifier::points([5, 2, 9, 1], null, 4500, 30000))->toBe(0)
        ->and(BookOrderVerifier::points([5, 2, 9, 1], [1, 2, 5, 9], 31000, 30000))->toBe(50);
});

it('recomputes the score from the answers and accepts an exact claim', function () {
    $result = (new BookOrderVerifier)->verify(boRound(), 525, 60000, boMoves(7), elapsedMs: 70000);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe(7 * 75);
});

it('flags a claim higher than the answers earn', function () {
    $result = (new BookOrderVerifier)->verify(boRound(), 7 * 75 + 1, 60000, boMoves(7));

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('Claimed');
});

it('flags a round with no answers', function () {
    $result = (new BookOrderVerifier)->verify(boRound(), 0, 60000, null);

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toBe('Expected one answer per question.');
});

it('flags an order that uses books not in the question', function () {
    $moves = boMoves(10);
    $moves[3]['order'] = [0, 1, 2, 3] === $moves[3]['order'] ? [0, 1, 2, 4] : [0, 1, 2, 3];

    $result = (new BookOrderVerifier)->verify(boRound(), 0, 60000, $moves);

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('is not an order of this question');
});

it('flags a submission that arrives after the time allowed', function () {
    $result = (new BookOrderVerifier)->verify(boRound(), 0, 60000, boMoves(0), elapsedMs: 395001);

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('past the time allowed');
});

it('seeds a Tamil and an English game that share the verifier', function () {
    $definitions = GamesSeeder::definitions();

    expect($definitions['book-order'])
        ->name->toBe('Book Order (Tamil)')
        ->config->toMatchArray(['language' => 'ta'])
        ->verifier->toBe(BookOrderVerifier::class)
        ->and($definitions['book-order-english'])
        ->name->toBe('Book Order (English)')
        ->config->toMatchArray(['language' => 'en'])
        ->verifier->toBe(BookOrderVerifier::class);
});
