<?php

use App\Games\Verifiers\SlidePuzzleVerifier;
use App\Models\Game;
use App\Models\Round;
use App\Models\SlidePicture;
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
function slideSolution(string $seed, int $stages = 3, int $gapMs = 400, ?array $boards = null): array
{
    $verifier = new SlidePuzzleVerifier;
    $moves = [];
    $t = 0;
    for ($stage = 0; $stage < $stages; $stage++) {
        foreach (array_slice(array_reverse($verifier->board($seed, $stage, $boards)['walk']), 1) as $i) {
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

it('charges for every peek after the first three', function () {
    $round = slideRound();
    $moves = slideSolution('slide-seed', 1);
    $peeks = array_fill(0, 5, ['t' => 0, 'i' => -1]);

    expect(slideMaximum($round, [...$peeks, ...$moves]))->toBe(slideMaximum($round, $moves) - 50);
});

it('charges once for showing numbers', function () {
    $round = slideRound();
    $moves = slideSolution('slide-seed', 1);
    $numbers = [['t' => 0, 'i' => -2], ['t' => 0, 'i' => -2]];

    expect(slideMaximum($round, [...$numbers, ...$moves]))->toBe(slideMaximum($round, $moves) - 200);
});

it('flags a peek after numbers were shown', function () {
    $round = slideRound();
    $moves = [['t' => 0, 'i' => -2], ['t' => 0, 'i' => -1], ...slideSolution('slide-seed', 1)];

    $result = (new SlidePuzzleVerifier)->verify($round, 0, $moves[array_key_last($moves)]['t'], $moves);

    expect($result->verified)->toBeFalse()
        ->and($result->reason)->toContain('peek after numbers');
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

function pictureRound(string $seed = 'slide-seed'): Round
{
    $round = slideRound($seed);
    $round->update(['puzzle_id' => SlidePicture::factory()->create()->id]);

    return $round;
}

it('plays a round with a picture on one 4x4 board', function () {
    $round = pictureRound();
    $moves = slideSolution('slide-seed', 1, boards: SlidePuzzleVerifier::SINGLE_STAGE);
    $score = slideMaximum($round, $moves);

    $result = (new SlidePuzzleVerifier)->verify($round, $score, $moves[array_key_last($moves)]['t'], $moves);

    expect(SlidePuzzleVerifier::stagesFor($round))->toBe(SlidePuzzleVerifier::SINGLE_STAGE)
        ->and($result->verified)->toBeTrue()
        ->and($score)->toBeGreaterThan(800)->toBeLessThanOrEqual(1200 + 100 + SlidePuzzleVerifier::TIME_BONUS_PER_SECOND * 300);
});

it('flags a move after the single picture is solved', function () {
    $round = pictureRound();
    $moves = slideSolution('slide-seed', 1, boards: SlidePuzzleVerifier::SINGLE_STAGE);
    $last = $moves[array_key_last($moves)];
    $moves[] = ['t' => $last['t'] + 400, 'i' => $last['i']];

    $result = (new SlidePuzzleVerifier)->verify($round, 0, $last['t'] + 400, $moves);

    expect($result->verified)->toBeFalse()->and($result->reason)->toContain('after the last picture');
});

it('keeps the three boards for an older round without a picture', function () {
    expect(SlidePuzzleVerifier::stagesFor(slideRound()))->toBe(SlidePuzzleVerifier::STAGES);
});

it('scrambles a 5x5 practice board that can be solved', function () {
    $boards = [['cols' => 5, 'rows' => 5, 'base' => 0, 'bonus' => 0]];
    $board = (new SlidePuzzleVerifier)->board('practice:x', 0, $boards);

    expect($board['tiles'])->toHaveCount(25)
        ->and($board['tiles'])->not->toBe(range(0, 24))
        ->and($board['walk'])->not->toBeEmpty();
});

it('is registered by the seeder', function () {
    expect(GamesSeeder::definitions()['slide-puzzle']['verifier'])->toBe(SlidePuzzleVerifier::class);
});
