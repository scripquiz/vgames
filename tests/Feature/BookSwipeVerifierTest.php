<?php

use App\Games\Verifiers\BookSwipeVerifier;
use App\Models\Game;
use App\Models\Round;

const BS_SEED = '0123456789abcdef';

function bsRound(string $seed = BS_SEED): Round
{
    $game = Game::factory()->create(['verifier' => BookSwipeVerifier::class]);

    return Round::factory()->for($game)->create(['seed' => $seed]);
}

/**
 * Swipe the first $count books 1.5 s apart. $wrong lists book numbers swiped the wrong way
 * and $expired those left to run out.
 *
 * @param  list<int>  $wrong
 * @param  list<int>  $expired
 * @return list<array{n: int, d: string, t: int}>
 */
function bsMoves(int $count, array $wrong = [], array $expired = [], string $seed = BS_SEED): array
{
    $sequence = (new BookSwipeVerifier)->sequence($seed, $count);
    $moves = [];
    foreach ($sequence as $n => $book) {
        $right = $book < BookSwipeVerifier::OT_COUNT ? 'l' : 'r';
        $flip = $right === 'l' ? 'r' : 'l';
        $d = in_array($n, $expired, true) ? 'x' : (in_array($n, $wrong, true) ? $flip : $right);
        $moves[] = ['n' => $n, 'd' => $d, 't' => 1500 * ($n + 1)];
    }

    return $moves;
}

it('replays the same book sequence for the same seed', function () {
    $verifier = new BookSwipeVerifier;
    $sequence = $verifier->sequence(BS_SEED, 50);

    expect($sequence)->toBe($verifier->sequence(BS_SEED, 50))
        ->and($sequence)->not->toBe($verifier->sequence('fedcba9876543210', 50))
        ->and(min($sequence))->toBeGreaterThanOrEqual(0)
        ->and(max($sequence))->toBeLessThan(BookSwipeVerifier::BOOK_COUNT);
});

it('verifies a perfect game with the streak bonus', function () {
    $moves = bsMoves(20);
    $expected = BookSwipeVerifier::points(array_fill(0, 20, 'c'));

    $result = (new BookSwipeVerifier)->verify(bsRound(), $expected, 30000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe($expected);
});

it('scores streaks, wrong swipes and expiries', function (array $outcomes, int $points) {
    expect(BookSwipeVerifier::points($outcomes))->toBe($points);
})->with([
    'three in a row' => [['c', 'c', 'c'], 10 + 12 + 14],
    'wrong resets the streak' => [['c', 'c', 'w', 'c'], 10 + 12 - 10 + 10],
    'expiry resets the streak' => [['c', 'c', 'x', 'c'], 10 + 12 - 2 + 10],
    'streak bonus is capped' => [array_fill(0, 12, 'c'), 10 * 12 + 2 * (0 + 1 + 2 + 3 + 4 + 5 + 6 + 7 + 8 + 9 + 10 + 10)],
    'never below zero' => [['w', 'w', 'x'], 0],
]);

it('recomputes the score from the moves', function () {
    $moves = bsMoves(10, wrong: [3], expired: [6]);
    $outcomes = ['c', 'c', 'c', 'w', 'c', 'c', 'x', 'c', 'c', 'c'];

    $result = (new BookSwipeVerifier)->verify(bsRound(), 0, 20000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe(BookSwipeVerifier::points($outcomes));
});

it('flags a claim above what the moves earn', function () {
    $moves = bsMoves(5);
    $claimable = BookSwipeVerifier::points(array_fill(0, 5, 'c'));

    $result = (new BookSwipeVerifier)->verify(bsRound(), $claimable + 1, 10000, $moves);

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('Claimed');
});

it('flags a score with no moves', function () {
    expect((new BookSwipeVerifier)->verify(bsRound(), 10, 10000, [])->verified)->toBeFalse();
});

it('flags forged moves', function (callable $forge) {
    $moves = $forge(bsMoves(5));

    expect((new BookSwipeVerifier)->verify(bsRound(), 0, 10000, $moves)->verified)->toBeFalse();
})->with([
    'bad direction' => [fn (array $m) => array_replace($m, [0 => ['n' => 0, 'd' => 'u', 't' => 1500]])],
    'duplicate book' => [fn (array $m) => array_replace($m, [1 => ['n' => 0, 'd' => 'l', 't' => 3000]])],
    'book before it spawned' => [fn (array $m) => array_replace($m, [0 => ['n' => 9, 'd' => 'l', 't' => 1500]])],
    'time going backwards' => [fn (array $m) => array_replace($m, [2 => ['n' => 2, 'd' => 'l', 't' => 100]])],
    'non-integer book' => [fn (array $m) => array_replace($m, [0 => ['n' => '0', 'd' => 'l', 't' => 1500]])],
]);

it('flags a burst of swipes', function () {
    $moves = [];
    foreach ((new BookSwipeVerifier)->sequence(BS_SEED, 6) as $n => $book) {
        $moves[] = ['n' => $n, 'd' => $book < BookSwipeVerifier::OT_COUNT ? 'l' : 'r', 't' => 5000 + $n * 100];
    }

    $result = (new BookSwipeVerifier)->verify(bsRound(), 0, 30000, $moves);

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('same instant');
});

it('flags moves past the time limit and late submissions', function () {
    $late = [['n' => 0, 'd' => 'l', 't' => 190000]];

    expect((new BookSwipeVerifier)->verify(bsRound(), 0, 190000, $late)->verified)->toBeFalse()
        ->and((new BookSwipeVerifier)->verify(bsRound(), 0, 10000, bsMoves(3), null, 250000)->verified)->toBeFalse();
});

it('shows every book once per cycle and never the same book twice in a row', function () {
    $sequence = (new BookSwipeVerifier)->sequence(BS_SEED, BookSwipeVerifier::BOOK_COUNT * 3);

    foreach (array_chunk($sequence, BookSwipeVerifier::BOOK_COUNT) as $cycle) {
        expect(array_unique($cycle))->toHaveCount(BookSwipeVerifier::BOOK_COUNT);
    }

    foreach ($sequence as $i => $book) {
        if ($i > 0) {
            expect($book)->not->toBe($sequence[$i - 1]);
        }
    }
});
