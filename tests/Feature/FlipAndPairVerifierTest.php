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

it('builds a 25 card deck with twelve pairs and one trap', function () {
    $deck = (new FlipAndPairVerifier)->deck(FP_SEED);
    $counts = array_count_values($deck);

    expect($deck)->toHaveCount(25)
        ->and($counts[FlipAndPairVerifier::TRAP_ID])->toBe(1)
        ->and($deck)->toBe((new FlipAndPairVerifier)->deck(FP_SEED))
        ->and((new FlipAndPairVerifier)->deck(FP_SEED, 'other'))->not->toBe($deck);
});

it('verifies a perfect game and uses the replayed score', function () {
    $moves = fpPerfectMoves();

    $result = (new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->flag)->toBeFalse()
        ->and($result->score)->toBe(FlipAndPairVerifier::points(12, 25 * (11 * 12 / 2), 0, false, 24_000, 300_000));
});

it('flags a score above what the moves can earn', function () {
    $result = (new FlipAndPairVerifier)->verify(fpRound(), 999_999, 30_000, fpPerfectMoves());

    expect($result->flag)->toBeTrue();
});

it('flags a score claimed without moves', function () {
    expect((new FlipAndPairVerifier)->verify(fpRound(), 500, 30_000, [])->flag)->toBeTrue();
});

it('flags a pair attempt that includes the trap', function () {
    $deck = (new FlipAndPairVerifier)->deck(FP_SEED);
    $trap = array_search(FlipAndPairVerifier::TRAP_ID, $deck, true);
    $other = $trap === 0 ? 1 : 0;

    $result = (new FlipAndPairVerifier)->verify(fpRound(), 1, 30_000, [['t' => 2000, 'c' => [$trap, $other]]]);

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
