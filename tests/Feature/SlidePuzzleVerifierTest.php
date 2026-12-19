<?php

use App\Games\Verifiers\SlidePuzzleVerifier;
use App\Models\Game;
use App\Models\Round;
use Database\Seeders\GamesSeeder;

function slideRound(string $seed = 'slide-seed'): Round
{
    $game = Game::factory()->create(['verifier' => SlidePuzzleVerifier::class, 'config' => ['time_limit' => 300]]);

    return Round::factory()->for($game)->create(['seed' => $seed]);
}

/**
 * Solves boards by undoing the shuffle one tile at a time.
 *
 * @return list<array{t: int, i: int}>
 */
function slideSolution(string $seed, int $stages = 3, int $gapMs = 400): array
{
    $verifier = new SlidePuzzleVerifier;
    $moves = [];
    $t = 0;
    for ($stage = 0; $stage < $stages; $stage++) {
        foreach (array_slice(array_reverse($verifier->board($seed, $stage)['walk']), 1) as $i) {
            $moves[] = ['t' => $t += $gapMs, 'i' => $i];
        }
    }

    return $moves;
}

/**
 * The most a run of the given moves can earn, read from the flag message of an absurd claim.
 *
 * @param  list<array{t: int, i: int}>  $moves
 */
function slideMaximum(Round $round, array $moves): int
{
    $durationMs = $moves === [] ? 0 : $moves[array_key_last($moves)]['t'];
    $result = (new SlidePuzzleVerifier)->verify($round, 1_000_000, $durationMs, $moves);
    preg_match('/at most (\d+)/', (string) $result->reason, $matches);

    return (int) $matches[1];
}

it('accepts a clean run of all three pictures', function () {
    $round = slideRound();
    $moves = slideSolution('slide-seed');
    $score = slideMaximum($round, $moves);

    $result = (new SlidePuzzleVerifier)->verify($round, $score, $moves[array_key_last($moves)]['t'], $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->score)->toBe($score)
        ->and($score)->toBeGreaterThan(2400);
});

it('pays for a finished first picture and nothing for time', function () {
    $round = slideRound();
    $moves = slideSolution('slide-seed', 1);

    expect(slideMaximum($round, $moves))->toBeGreaterThanOrEqual(450)->toBeLessThanOrEqual(550);
});

it('charges for every peek after the first', function () {
    $round = slideRound();
    $moves = slideSolution('slide-seed', 1);
    $peeks = [['t' => 0, 'i' => -1], ['t' => 0, 'i' => -1], ['t' => 0, 'i' => -1]];

    expect(slideMaximum($round, [...$peeks, ...$moves]))->toBe(slideMaximum($round, $moves) - 50);
});

it('flags a run that does not add up', function (Closure $tamper, string $reason) {
    $round = slideRound();
    $moves = slideSolution('slide-seed');
    [$score, $moves] = $tamper($moves, slideMaximum($round, $moves));
    $durationMs = $moves === [] ? 0 : max(array_column($moves, 't'));

    $result = (new SlidePuzzleVerifier)->verify($round, $score, $durationMs, $moves);

    expect($result->verified)->toBeFalse()->and($result->reason)->toContain($reason);
})->with([
    'inflated score' => [fn (array $moves, int $max) => [$max + 1, $moves], 'earn at most'],
    'score without moves' => [fn (array $moves, int $max) => [$max, []], 'without any moves'],
    'illegal slide' => [fn (array $moves, int $max) => [$max, [['t' => 400, 'i' => 99]]], 'not a legal slide'],
    'machine speed' => [fn (array $moves, int $max) => [$max, array_map(
        fn (array $move, int $n) => ['t' => ($n + 1) * 60, 'i' => $move['i']], $moves, array_keys($moves),
    )], 'implausibly fast'],
    'slides on top of each other' => [fn (array $moves, int $max) => [$max, array_map(
        fn (array $move) => ['t' => 400, 'i' => $move['i']], $moves,
    )], 'implausibly soon'],
    'moves after finishing' => [fn (array $moves, int $max) => [$max, [...$moves, ['t' => 299_000, 'i' => 0]]], 'after the last picture'],
]);

it('flags a submission that arrives long after the clock and the verse pauses', function () {
    $result = (new SlidePuzzleVerifier)->verify(slideRound(), 0, 1000, [], null, 340_000);

    expect($result->verified)->toBeFalse()->and($result->reason)->toContain('past the time limit');
});

it('is registered by the seeder', function () {
    expect(GamesSeeder::definitions()['slide-puzzle']['verifier'])->toBe(SlidePuzzleVerifier::class);
});
