<?php

use App\Games\Verifiers\WordSearchVerifier;
use App\Models\Game;
use App\Models\Round;
use Database\Seeders\GamesSeeder;

const WS_SEED = '0123456789abcdef';

function wsRound(string $seed = WS_SEED): Round
{
    $game = Game::factory()->create(['verifier' => WordSearchVerifier::class]);

    return Round::factory()->for($game)->create(['seed' => $seed]);
}

/** @return list<array{w: string, c: array<int>, t: int}> */
function wsMoves(string $seed = WS_SEED, ?int $count = null): array
{
    $placed = (new WordSearchVerifier)->generate($seed)['placed'];

    return array_map(
        fn ($p, $i) => ['w' => $p['word'], 'c' => $p['cells'], 't' => ($i + 1) * 5000],
        array_slice($placed, 0, $count),
        array_keys(array_slice($placed, 0, $count)),
    );
}

it('generates the same puzzle for the same seed', function () {
    $verifier = new WordSearchVerifier;

    $a = $verifier->generate(WS_SEED);
    $b = $verifier->generate(WS_SEED);

    expect($a)->toBe($b)
        ->and($a['placed'])->not->toBeEmpty()
        ->and($a['grid'])->toHaveCount($a['size']);

    foreach ($a['grid'] as $row) {
        expect($row)->toHaveCount($a['size']);
        foreach ($row as $cell) {
            expect($cell)->not->toBe('');
        }
    }
});

it('places every word where its cells say it is', function () {
    $puzzle = (new WordSearchVerifier)->generate('fedcba9876543210');

    foreach ($puzzle['placed'] as $p) {
        [$r1, $c1, $r2, $c2] = $p['cells'];
        $dr = $r2 <=> $r1;
        $dc = $c2 <=> $c1;
        $segments = explode('|', $p['word']);
        foreach ($segments as $i => $seg) {
            expect($puzzle['grid'][$r1 + $dr * $i][$c1 + $dc * $i])->toBe($seg);
        }
    }
});

/** Score for $n words found 5 s apart: 90 each, plus the finish bonus when all were found. */
function wsExpected(int $n, bool $completed): int
{
    return $n * 90 + ($completed ? intdiv(300_000 - $n * 5000, 2000) : 0);
}

it('verifies a genuine game and uses the replayed score', function () {
    $round = wsRound();
    $moves = wsMoves();

    $result = (new WordSearchVerifier)->verify($round, 1, 600_000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->flag)->toBeFalse()
        ->and($result->score)->toBe(wsExpected(count($moves), true));
});

it('verifies a partial game without a finish bonus', function () {
    $round = wsRound();
    $moves = wsMoves(count: 2);

    $result = (new WordSearchVerifier)->verify($round, 180, 60_000, $moves);

    expect($result->verified)->toBeTrue()->and($result->score)->toBe(180);
});

it('flags a claim above the replayed points', function () {
    $moves = wsMoves(count: 2);

    $result = (new WordSearchVerifier)->verify(wsRound(), 181, 60_000, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain('earn 180');
});

it('flags impossible move times', function (callable $tamper) {
    $moves = wsMoves(count: 2);
    $moves = $tamper($moves);

    $result = (new WordSearchVerifier)->verify(wsRound(), 0, 60_000, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain('impossible time');
})->with([
    'decreasing' => [fn ($m) => [$m[0], [...$m[1], 't' => 1000]]],
    'after the end' => [fn ($m) => [$m[0], [...$m[1], 't' => 60_001]]],
    'negative' => [fn ($m) => [[...$m[0], 't' => -1], $m[1]]],
    'missing' => [fn ($m) => [array_diff_key($m[0], ['t' => 0]), $m[1]]],
    'not an int' => [fn ($m) => [[...$m[0], 't' => '5000'], $m[1]]],
]);

it('scores faster finds higher', function () {
    expect(WordSearchVerifier::points([1000], false, 300_000))->toBe(98)
        ->and(WordSearchVerifier::points([30_000], false, 300_000))->toBe(50)
        ->and(WordSearchVerifier::points([2000, 3000], false, 300_000))->toBe(96 + 98)
        ->and(WordSearchVerifier::points([], true, 300_000))->toBe(0);
});

it('adds the finish bonus only when every word is found', function () {
    expect(WordSearchVerifier::points([100_000], true, 300_000))->toBe(50 + 100)
        ->and(WordSearchVerifier::points([100_000], false, 300_000))->toBe(50)
        ->and(WordSearchVerifier::points([0], true, 300_000))->toBe(100 + 150)
        ->and(WordSearchVerifier::points([300_000], true, 300_000))->toBe(50);
});

it('verifies a zero score with no moves', function () {
    $result = (new WordSearchVerifier)->verify(wsRound(), 0, 1_200_000, null);

    expect($result->verified)->toBeTrue()->and($result->score)->toBe(0);
});

it('flags a score with no moves', function () {
    $result = (new WordSearchVerifier)->verify(wsRound(), 5, 60_000, null);

    expect($result->flag)->toBeTrue()->and($result->verified)->toBeFalse();
});

it('flags a score higher than the words found', function () {
    $moves = wsMoves(count: 2);

    $result = (new WordSearchVerifier)->verify(wsRound(), 10_000, 60_000, $moves);

    expect($result->flag)->toBeTrue();
});

it('flags a word submitted twice', function () {
    $moves = wsMoves(count: 1);
    $moves[] = $moves[0];

    $result = (new WordSearchVerifier)->verify(wsRound(), 2, 60_000, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain('twice');
});

it('flags a selection that does not spell a puzzle word', function () {
    $moves = wsMoves(count: 1);
    $moves[0]['c'] = [0, 0, 0, 1];
    $moves[0]['w'] = 'NOPE';

    $result = (new WordSearchVerifier)->verify(wsRound(), 1, 60_000, $moves);

    expect($result->flag)->toBeTrue();
});

it('flags a selection that is not a straight line', function () {
    $moves = wsMoves(count: 1);
    $moves[0]['c'] = [0, 0, 1, 3];

    $result = (new WordSearchVerifier)->verify(wsRound(), 1, 60_000, $moves);

    expect($result->flag)->toBeTrue();
});

it('flags cells outside the grid and malformed moves', function (mixed $move) {
    $result = (new WordSearchVerifier)->verify(wsRound(), 1, 60_000, [$move]);

    expect($result->flag)->toBeTrue();
})->with([
    'out of bounds' => [['w' => 'X', 'c' => [0, 0, 0, 99]]],
    'negative' => [['w' => 'X', 'c' => [-1, 0, 0, 0]]],
    'strings' => [['w' => 'X', 'c' => ['0', '0', '0', '1']]],
    'too few cells' => [['w' => 'X', 'c' => [0, 0]]],
    'no cells' => [['w' => 'X']],
    'not an array' => ['oops'],
]);

it('flags a word claimed at cells that spell something else', function () {
    $moves = wsMoves(count: 2);
    $moves[0]['w'] = $moves[1]['w'];

    $result = (new WordSearchVerifier)->verify(wsRound(), 2, 60_000, $moves);

    expect($result->flag)->toBeTrue();
});

it('flags an implausibly fast game', function () {
    $moves = array_map(fn ($m) => [...$m, 't' => 0], wsMoves());

    $result = (new WordSearchVerifier)->verify(wsRound(), 0, 500, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain('fast');
});

it('keeps the round word set but shuffles the grid for each layout seed', function () {
    $verifier = new WordSearchVerifier;
    $words = fn (array $p) => collect($p['placed'])->pluck('word')->sort()->values()->all();

    $base = $verifier->generate(WS_SEED);
    $a = $verifier->generate(WS_SEED, 'layout-a');
    $b = $verifier->generate(WS_SEED, 'layout-b');

    expect($words($a))->toBe($words($base))
        ->and($words($b))->toBe($words($base))
        ->and($a['grid'])->not->toBe($b['grid'])
        ->and($verifier->generate(WS_SEED, 'layout-a'))->toBe($a);
});

it('verifies moves against the attempt layout only', function () {
    $round = wsRound();
    $placed = (new WordSearchVerifier)->generate(WS_SEED, 'layout-a')['placed'];
    $moves = array_map(fn ($p, $i) => ['w' => $p['word'], 'c' => $p['cells'], 't' => ($i + 1) * 5000], $placed, array_keys($placed));

    $ok = (new WordSearchVerifier)->verify($round, count($moves), 600_000, $moves, 'layout-a');
    $wrong = (new WordSearchVerifier)->verify($round, count($moves), 600_000, $moves, 'layout-b');

    expect($ok->verified)->toBeTrue()
        ->and($ok->score)->toBe(wsExpected(count($moves), true))
        ->and($wrong->flag)->toBeTrue();
});

it('seeds the word search game and can be re-run', function () {
    $this->seed(GamesSeeder::class);
    $this->seed(GamesSeeder::class);

    $game = Game::query()->where('slug', 'word-search')->sole();

    expect($game->name)->toBe('Word Search')
        ->and($game->active)->toBeTrue()
        ->and($game->config)->toBe(['time_limit' => 300])
        ->and($game->verifierInstance())->toBeInstanceOf(WordSearchVerifier::class);
});

it('ships a word search module for the game loader', function () {
    expect(resource_path('games/word-search/index.js'))->toBeFile()
        ->and(resource_path('games/word-search/generator.js'))->toBeFile()
        ->and(resource_path('games/word-search/puzzles.json'))->toBeFile();
});

it('marks every puzzle LIVE or PRACTICE, keeping the two apart', function () {
    $puzzles = collect(json_decode(file_get_contents(resource_path('games/word-search/puzzles.json')), true, flags: JSON_THROW_ON_ERROR));
    $names = fn (string $mode) => $puzzles->where('mode', $mode)->pluck('name');

    expect($puzzles->pluck('mode')->diff(['LIVE', 'PRACTICE'])->all())->toBe([])
        ->and($names('LIVE'))->not->toBeEmpty()
        ->and($names('LIVE')->intersect($names('PRACTICE'))->all())->toBe([]);
});

it('only ever picks a LIVE puzzle for a Live round', function () {
    $live = collect(json_decode(file_get_contents(resource_path('games/word-search/puzzles.json')), true))
        ->where('mode', 'LIVE')->pluck('name')->all();
    $verifier = new WordSearchVerifier;

    foreach (range(1, 100) as $i) {
        expect($verifier->puzzleKey("seed-{$i}"))->toBeIn($live);
    }
});

it('gives every puzzle a unique positive id', function () {
    $ids = array_column(json_decode(file_get_contents(resource_path('games/word-search/puzzles.json')), true), 'id');

    expect($ids)->each->toBeInt()->toBeGreaterThan(0)
        ->and(array_unique($ids))->toHaveCount(count($ids));
});

it('builds and verifies the puzzle named by the round, not the one the seed would draw', function () {
    $verifier = new WordSearchVerifier;
    $drawn = $verifier->generate(WS_SEED)['name'];
    $id = collect($verifier->livePuzzleIds())
        ->first(fn (int $id) => $verifier->puzzleKey(WS_SEED, $id) !== $drawn);
    $puzzle = $verifier->generate(WS_SEED, puzzleId: $id);

    $round = wsRound(WS_SEED);
    $round->puzzle_id = $id;
    $first = $puzzle['placed'][0];
    $moves = [['w' => $first['word'], 'c' => $first['cells'], 't' => 5000]];

    expect($puzzle['name'])->not->toBe($drawn)
        ->and($verifier->verify($round, 50, 10000, $moves)->verified)->toBeTrue();
});
