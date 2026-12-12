<?php

use App\Games\Verifiers\BookTapVerifier;
use App\Models\Game;
use App\Models\Round;

const BT_SEED = '0123456789abcdef';

function btRound(string $seed = BT_SEED): Round
{
    $game = Game::factory()->create(['verifier' => BookTapVerifier::class]);

    return Round::factory()->for($game)->create(['seed' => $seed]);
}

/**
 * Phase 0 moves: every New Testament book is tapped 500 ms after it spawns (n * 800 ms),
 * and the first $wrong Old Testament books are tapped by mistake.
 *
 * @return array{moves: list<array<string, int|string>>, outcomes: list<array<string, mixed>>}
 */
function btPhaseZero(int $correct, int $wrong = 0, string $seed = BT_SEED): array
{
    $moves = [];
    $outcomes = [];
    foreach ((new BookTapVerifier)->sequence($seed, 37) as $n => $book) {
        $isNewTestament = $book >= BookTapVerifier::OT_COUNT;
        if ($isNewTestament && $correct > 0) {
            $correct--;
            $outcomes[] = ['k' => 'c', 'fast' => true, 'first' => false];
        } elseif (! $isNewTestament && $wrong > 0) {
            $wrong--;
            $outcomes[] = ['k' => 'w'];
        } else {
            continue;
        }
        $moves[] = ['n' => $n, 'p' => 0, 's' => $n * 800, 't' => $n * 800 + 500, 'k' => 't'];
    }

    return ['moves' => $moves, 'outcomes' => $outcomes];
}

it('picks the same targets for the same seed, starting with the New Testament', function () {
    $verifier = new BookTapVerifier;
    $phases = $verifier->phaseTargets(BT_SEED);

    expect($phases)->toBe($verifier->phaseTargets(BT_SEED))
        ->and($phases)->toHaveCount(BookTapVerifier::PHASE_COUNT)
        ->and($phases[0])->toBeTrue()
        ->and(count(array_filter($phases)))->toBe(3);
});

it('replays the same book sequence for the same seed', function () {
    $verifier = new BookTapVerifier;
    $sequence = $verifier->sequence(BT_SEED, 80);

    expect($sequence)->toBe($verifier->sequence(BT_SEED, 80))
        ->and($sequence)->not->toBe($verifier->sequence('fedcba9876543210', 80))
        ->and(array_unique(array_slice($sequence, 0, BookTapVerifier::BOOK_COUNT)))->toHaveCount(BookTapVerifier::BOOK_COUNT);
});

it('scores streaks, bonuses, wrong taps and expiries', function (array $outcomes, int $points) {
    expect(BookTapVerifier::points($outcomes))->toBe($points);
})->with([
    'plain correct' => [[['k' => 'c']], 10],
    'fast correct' => [[['k' => 'c', 'fast' => true]], 13],
    'first after a switch' => [[['k' => 'c', 'first' => true]], 15],
    'three in a row' => [[['k' => 'c'], ['k' => 'c'], ['k' => 'c']], 10 + 12 + 14],
    'wrong resets the streak' => [[['k' => 'c'], ['k' => 'c'], ['k' => 'w'], ['k' => 'c']], 10 + 12 - 10 + 10],
    'expiry resets the streak' => [[['k' => 'c'], ['k' => 'c'], ['k' => 'x'], ['k' => 'c']], 10 + 12 - 5 + 10],
    'streak bonus is capped' => [array_fill(0, 12, ['k' => 'c']), 10 * 12 + 2 * (0 + 1 + 2 + 3 + 4 + 5 + 6 + 7 + 8 + 9 + 10 + 10)],
    'never below zero' => [[['k' => 'w'], ['k' => 'x']], 0],
]);

it('recomputes the score from the moves', function () {
    ['moves' => $moves, 'outcomes' => $outcomes] = btPhaseZero(5, 2);

    $result = (new BookTapVerifier)->verify(btRound(), 0, 40000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe(BookTapVerifier::points($outcomes));
});

it('accepts a claim equal to what the moves earn', function () {
    ['moves' => $moves, 'outcomes' => $outcomes] = btPhaseZero(8);
    $claimable = BookTapVerifier::points($outcomes);

    $result = (new BookTapVerifier)->verify(btRound(), $claimable, 40000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe($claimable);
});

it('flags a claim above what the moves earn', function () {
    ['moves' => $moves, 'outcomes' => $outcomes] = btPhaseZero(5);

    $result = (new BookTapVerifier)->verify(btRound(), BookTapVerifier::points($outcomes) + 1, 40000, $moves);

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('Claimed');
});

it('flags a score with no moves', function () {
    expect((new BookTapVerifier)->verify(btRound(), 10, 10000, [])->verified)->toBeFalse();
});

it('flags forged moves', function (callable $forge) {
    $moves = $forge(btPhaseZero(5)['moves']);

    expect((new BookTapVerifier)->verify(btRound(), 0, 40000, $moves)->verified)->toBeFalse();
})->with([
    'bad kind' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 'k' => 'z']])],
    'wrong phase' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 'p' => 2]])],
    'duplicate book' => [fn (array $m) => array_replace($m, [1 => [...$m[1], 'n' => $m[0]['n']]])],
    'book before it spawned' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 'n' => 50]])],
    'tap before a person could react' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 't' => $m[0]['s'] + 50]])],
    'tap before spawn' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 't' => $m[0]['s'] - 1]])],
    'time going backwards' => [fn (array $m) => array_replace($m, [2 => [...$m[2], 't' => 100]])],
    'non-integer book' => [fn (array $m) => array_replace($m, [0 => [...$m[0], 'n' => '0']])],
]);

it('flags a burst of taps', function () {
    $moves = [];
    foreach (range(0, 5) as $n) {
        $moves[] = ['n' => $n, 'p' => 0, 's' => 5000, 't' => 5500 + $n * 50, 'k' => 't'];
    }

    $result = (new BookTapVerifier)->verify(btRound(), 0, 40000, $moves);

    expect($result->verified)->toBeFalse();
});

it('flags moves past the time limit and late submissions', function () {
    $late = [['n' => 0, 'p' => 5, 's' => 150000, 't' => 150500, 'k' => 't']];
    $pastLimit = [['n' => 225, 'p' => 5, 's' => 180000, 't' => 183000, 'k' => 'x']];

    expect((new BookTapVerifier)->verify(btRound(), 0, 190000, $pastLimit)->verified)->toBeFalse()
        ->and((new BookTapVerifier)->verify(btRound(), 0, 10000, $late, null, 250000)->verified)->toBeFalse();
});
