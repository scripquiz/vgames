<?php

use App\Games\Verifiers\NameSearchVerifier;
use App\Models\Game;
use App\Models\Round;

const NS_SEED = '0123456789abcdef';

function nsRound(string $seed = NS_SEED): Round
{
    $game = Game::factory()->create(['verifier' => NameSearchVerifier::class]);

    return Round::factory()->for($game)->create(['seed' => $seed]);
}

/**
 * Find moves 5 s apart: the ordinary names first, then JESUS and CHRIST.
 *
 * @return list<array{w: string, c: array<int>, t: int}>
 */
function nsMoves(string $seed = NS_SEED, ?int $count = null): array
{
    $placed = (new NameSearchVerifier)->generate($seed)['placed'];
    usort($placed, fn ($a, $b) => in_array($a['word'], NameSearchVerifier::SPECIALS, true)
        <=> in_array($b['word'], NameSearchVerifier::SPECIALS, true));

    $moves = [];
    foreach (array_slice($placed, 0, $count) as $i => $p) {
        $moves[] = ['w' => $p['word'], 'c' => $p['cells'], 't' => ($i + 1) * 5000];
    }

    return $moves;
}

/** @param  list<array{w: string, t: int}>  $moves */
function nsFinds(array $moves): array
{
    return array_map(fn ($m) => [$m['w'], $m['t']], array_values(array_filter($moves, fn ($m) => isset($m['w']))));
}

it('generates the same puzzle for the same seed with both specials and 12 names', function () {
    $verifier = new NameSearchVerifier;

    $a = $verifier->generate(NS_SEED);

    expect($a)->toBe($verifier->generate(NS_SEED))
        ->and($a['placed'])->toHaveCount(12)
        ->and(array_column($a['placed'], 'word'))->toContain('JESUS', 'CHRIST');

    foreach ($a['placed'] as $p) {
        [$r1, $c1, $r2, $c2] = $p['cells'];
        $dr = $r2 <=> $r1;
        $dc = $c2 <=> $c1;
        foreach (str_split($p['word']) as $i => $letter) {
            expect($a['grid'][$r1 + $dr * $i][$c1 + $dc * $i])->toBe($letter);
        }
    }
});

it('keeps the same names under a different layout seed', function () {
    $verifier = new NameSearchVerifier;

    $base = array_column($verifier->generate(NS_SEED)['placed'], 'word');
    $alt = array_column($verifier->generate(NS_SEED, 'layout-1')['placed'], 'word');

    sort($base);
    sort($alt);
    expect($alt)->toBe($base);
});

it('verifies a full game and uses the replayed score', function () {
    $moves = nsMoves();

    $result = (new NameSearchVerifier)->verify(nsRound(), 1, 120_000, $moves);

    expect($result->verified)->toBeTrue()
        ->and($result->flag)->toBeFalse()
        ->and($result->score)->toBe(NameSearchVerifier::points(nsFinds($moves), 0, true));
});

it('verifies a partial game with hints', function () {
    $moves = nsMoves(count: 2);
    $hinted = (new NameSearchVerifier)->generate(NS_SEED)['placed'];
    $other = collect($hinted)->pluck('word')
        ->reject(fn ($w) => in_array($w, [...NameSearchVerifier::SPECIALS, $moves[0]['w'], $moves[1]['w']], true))
        ->values();
    $moves[] = ['h' => $other[0], 't' => 11_000];
    $moves[] = ['h' => $other[1], 't' => 12_000];

    $expected = NameSearchVerifier::points(nsFinds($moves), 2, false);
    $result = (new NameSearchVerifier)->verify(nsRound(), $expected, 60_000, $moves);

    expect($result->verified)->toBeTrue()->and($result->score)->toBe($expected);
});

it('flags a forged move', function () {
    $moves = nsMoves(count: 1);
    $moves[0]['w'] = 'MOSESX';

    $result = (new NameSearchVerifier)->verify(nsRound(), 10, 60_000, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain('not a name');
});

it('flags a name submitted twice', function () {
    $moves = nsMoves(count: 1);
    $moves[] = [...$moves[0], 't' => 6000];

    $result = (new NameSearchVerifier)->verify(nsRound(), 10, 60_000, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain('twice');
});

it('flags a special hinted before ten names are found', function () {
    $moves = [...nsMoves(count: 3), ['h' => 'JESUS', 't' => 16_000]];

    $result = (new NameSearchVerifier)->verify(nsRound(), 0, 60_000, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain('before it unlocks');
});

it('allows a special hint after ten names', function () {
    $moves = [...nsMoves(count: 10), ['h' => 'JESUS', 't' => 51_000]];

    $result = (new NameSearchVerifier)->verify(nsRound(), 0, 60_000, $moves);

    expect($result->verified)->toBeTrue();
});

it('flags a claim above the replayed points', function () {
    $moves = nsMoves(count: 2);
    $points = NameSearchVerifier::points(nsFinds($moves), 0, false);

    $result = (new NameSearchVerifier)->verify(nsRound(), $points + 1, 60_000, $moves);

    expect($result->flag)->toBeTrue()->and($result->reason)->toContain("earn {$points}");
});

it('flags a score with no moves and implausibly fast play', function () {
    expect((new NameSearchVerifier)->verify(nsRound(), 5, 60_000, null)->flag)->toBeTrue();

    $moves = array_map(fn ($m) => [...$m, 't' => 100], nsMoves(count: 5));
    expect((new NameSearchVerifier)->verify(nsRound(), 0, 1000, $moves)->reason)->toContain('implausibly fast');
});

it('scores names, specials, hints and the clean-sweep bonus', function () {
    expect(NameSearchVerifier::points([['MOSES', 10_000]], 0, false))->toBe(100)
        ->and(NameSearchVerifier::points([['MOSES', 60_000]], 0, false))->toBe(50)
        ->and(NameSearchVerifier::points([['JESUS', 29_999]], 0, false))->toBe(300)
        ->and(NameSearchVerifier::points([['CHRIST', 45_000]], 0, false))->toBe(150)
        ->and(NameSearchVerifier::points([['JESUS', 90_000]], 0, false))->toBe(100)
        ->and(NameSearchVerifier::points([['EVE', 70_000]], 1, false))->toBe(30)
        ->and(NameSearchVerifier::points([['EVE', 70_000]], 3, false))->toBe(0)
        ->and(NameSearchVerifier::points([['EVE', 70_000]], 0, true))->toBe(30 + 250)
        ->and(NameSearchVerifier::points([['EVE', 250_000]], 0, true))->toBe(30 + 200)
        ->and(NameSearchVerifier::points([['EVE', 70_000]], 1, true))->toBe(30);
});
