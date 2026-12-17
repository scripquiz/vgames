<?php

use App\Games\Verifiers\FlipAndPairVerifier;
use App\Models\Game;
use App\Models\Round;

const FP_SEED = '0123456789abcdef';

function fpRound(string $seed = FP_SEED): Round
{
    $game = Game::factory()->create(['verifier' => FlipAndPairVerifier::class, 'config' => ['time_limit' => 300]]);

    return Round::factory()->for($game)->create(['seed' => $seed]);
}

/**
 * Every pair found without a miss, 2 s apart.
 *
 * @return list<array{t: int, c: array<int>}>
 */
function fpPerfectMoves(string $seed = FP_SEED): array
{
    $deck = (new FlipAndPairVerifier)->deck($seed);
    $positions = [];
    foreach ($deck as $index => $id) {
        $positions[$id][] = $index;
    }

    $moves = [];
    for ($id = 0; $id < FlipAndPairVerifier::PAIR_COUNT; $id++) {
        $moves[] = ['t' => ($id + 1) * 2000, 'c' => $positions[$id]];
    }

    return $moves;
}

it('builds a 24 card deck with every pair twice', function () {
    $deck = (new FlipAndPairVerifier)->deck(FP_SEED);

    expect($deck)->toHaveCount(24)
        ->and(array_values(array_unique(array_count_values($deck))))->toBe([2])
        ->and($deck)->toBe((new FlipAndPairVerifier)->deck(FP_SEED))
        ->and((new FlipAndPairVerifier)->deck(FP_SEED, 'other'))->not->toBe($deck);
});

it('picks a stable golden pair that varies with the layout seed', function () {
    $verifier = new FlipAndPairVerifier;
    $golden = $verifier->goldenPair(FP_SEED);
    $others = collect(range(1, 30))->map(fn (int $n) => $verifier->goldenPair(FP_SEED, "layout-{$n}"));

    expect($golden)->toBeInt()->toBeBetween(0, 11)
        ->and($verifier->goldenPair(FP_SEED))->toBe($golden)
        ->and($others->unique()->count())->toBeGreaterThan(1)
        ->and($others->every(fn (int $id) => $id >= 0 && $id <= 11))->toBeTrue();
});

it('verifies a perfect game and uses the replayed score', function () {
    $moves = fpPerfectMoves();

    $result = (new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, $moves);
    $goldenMove = (new FlipAndPairVerifier)->goldenPair(FP_SEED) + 1;

    expect($result->verified)->toBeTrue()
        ->and($result->flag)->toBeFalse()
        ->and($result->score)->toBe(FlipAndPairVerifier::points(12, 25 * (11 * 12 / 2), 0, FlipAndPairVerifier::goldenBonus($goldenMove, $goldenMove), 24_000, 300_000));
});

it('flags a score above what the moves can earn', function () {
    $result = (new FlipAndPairVerifier)->verify(fpRound(), 999_999, 30_000, fpPerfectMoves());

    expect($result->flag)->toBeTrue();
});

it('flags a score claimed without moves', function () {
    expect((new FlipAndPairVerifier)->verify(fpRound(), 500, 30_000, [])->flag)->toBeTrue();
});

it('flags a single card move', function () {
    $result = (new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, [['t' => 2000, 'c' => [0]]]);

    expect($result->flag)->toBeTrue();
});

it('flags a pair attempt on the same card twice', function () {
    $result = (new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, [['t' => 2000, 'c' => [3, 3]]]);

    expect($result->flag)->toBeTrue();
});

it('awards the golden bonus only when the golden pair is matched', function () {
    $verifier = new FlipAndPairVerifier;
    $golden = $verifier->goldenPair(FP_SEED);
    $deck = $verifier->deck(FP_SEED);
    $positions = array_keys(array_filter($deck, fn (int $id) => $id === $golden));
    $otherId = $golden === 0 ? 1 : 0;
    $otherPositions = array_keys(array_filter($deck, fn (int $id) => $id === $otherId));

    $withGolden = $verifier->verify(fpRound(), 0, 30_000, [['t' => 2000, 'c' => $positions]]);
    $without = $verifier->verify(fpRound(), 0, 30_000, [['t' => 2000, 'c' => $otherPositions]]);

    expect($withGolden->score)->toBe(100 + 225)
        ->and($without->score)->toBe(100);
});

it('pays the golden pair more for an early find and a longer streak', function () {
    expect(FlipAndPairVerifier::goldenBonus(1, 1))->toBe(225)
        ->and(FlipAndPairVerifier::goldenBonus(5, 1))->toBe(193)
        ->and(FlipAndPairVerifier::goldenBonus(5, 5))->toBe(293)
        ->and(FlipAndPairVerifier::goldenBonus(40, 1))->toBe(125);
});

it('flags a score that claims a bigger golden bonus than the moves earn', function () {
    $verifier = new FlipAndPairVerifier;
    $golden = $verifier->goldenPair(FP_SEED);
    $positions = array_keys(array_filter($verifier->deck(FP_SEED), fn (int $id) => $id === $golden));

    $result = $verifier->verify(fpRound(), 326, 30_000, [['t' => 2000, 'c' => $positions]]);

    expect($result->flag)->toBeTrue();
});

it('flags a card that is already matched', function () {
    $moves = fpPerfectMoves();
    $moves[] = ['t' => 26_000, 'c' => $moves[0]['c']];

    expect((new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, $moves)->flag)->toBeTrue();
});

it('flags moves that come too quickly', function () {
    $moves = fpPerfectMoves();
    $moves[1]['t'] = $moves[0]['t'] + 100;

    expect((new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, $moves)->flag)->toBeTrue();
});

it('flags a submission long after the time limit', function () {
    $result = (new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, fpPerfectMoves(), null, 400_000);

    expect($result->flag)->toBeTrue();
});

it('does not count the opening preview against the time bonus', function () {
    $elapsedMs = 60_000;
    $result = (new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, fpPerfectMoves(), null, $elapsedMs);
    $goldenMove = (new FlipAndPairVerifier)->goldenPair(FP_SEED) + 1;
    $finishMs = $elapsedMs - FlipAndPairVerifier::PREVIEW_MS - FlipAndPairVerifier::NETWORK_ALLOWANCE_MS;

    expect($result->score)->toBe(FlipAndPairVerifier::points(12, 25 * (11 * 12 / 2), 0, FlipAndPairVerifier::goldenBonus($goldenMove, $goldenMove), $finishMs, 300_000));
});
