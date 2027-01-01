<?php

use App\Enums\OverallPeriod;
use App\Enums\ScoreRule;
use App\Enums\UserStatus;
use App\Models\Game;
use App\Models\OverallArchive;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\Score;
use App\Models\Setting;
use App\Models\User;
use App\Services\RoundRanker;
use Illuminate\Support\Facades\Cache;

function ranker(): RoundRanker
{
    return app(RoundRanker::class);
}

/** @return list<int> user ids in finishing order */
function finishingOrder(Round $round): array
{
    return RoundResult::query()->where('round_id', $round->id)->orderBy('rank')->pluck('user_id')->all();
}

it('ranks by score, then by time, then by who submitted first', function () {
    $round = Round::factory()->ended()->create();
    $slow = Score::factory()->for($round)->create(['score' => 100, 'duration_ms' => 9000]);
    $fast = Score::factory()->for($round)->create(['score' => 100, 'duration_ms' => 5000]);
    $best = Score::factory()->for($round)->create(['score' => 200, 'duration_ms' => 9000]);
    $late = Score::factory()->for($round)->create(['score' => 100, 'duration_ms' => 9000, 'created_at' => now()->addMinute()]);

    ranker()->finalize($round);

    expect(finishingOrder($round))->toBe([$best->user_id, $fast->user_id, $slow->user_id, $late->user_id])
        ->and($round->fresh()->finalized_at)->not->toBeNull();
});

it('ranks lowest first for ascending games', function () {
    $round = Round::factory()->for(Game::factory()->ascending())->ended()->create();
    $high = Score::factory()->for($round)->create(['score' => 50]);
    $low = Score::factory()->for($round)->create(['score' => 10]);

    ranker()->finalize($round);

    expect(finishingOrder($round))->toBe([$low->user_id, $high->user_id]);
});

it('keeps each player best score, or the first one when the game says so', function () {
    $user = User::factory()->approved()->create();

    $best = Round::factory()->for(Game::factory()->state(['score_rule' => ScoreRule::Best]))->ended()->create();
    Score::factory()->for($best)->for($user)->create(['score' => 10, 'created_at' => now()->subMinutes(2)]);
    Score::factory()->for($best)->for($user)->create(['score' => 90, 'created_at' => now()->subMinute()]);

    $first = Round::factory()->for(Game::factory()->firstAttemptCounts())->ended()->create();
    Score::factory()->for($first)->for($user)->create(['score' => 10, 'created_at' => now()->subMinutes(2)]);
    Score::factory()->for($first)->for($user)->create(['score' => 90, 'created_at' => now()->subMinute()]);

    expect(ranker()->standings($best)->pluck('score')->all())->toBe([90])
        ->and(ranker()->standings($first)->pluck('score')->all())->toBe([10]);
});

it('leaves out flagged scores and players who are not approved', function () {
    $round = Round::factory()->ended()->create();
    $ok = Score::factory()->for($round)->create(['score' => 10]);
    Score::factory()->for($round)->flagged()->create(['score' => 999]);
    Score::factory()->for($round)->for(User::factory())->create(['score' => 999]);

    ranker()->finalize($round);

    expect(finishingOrder($round))->toBe([$ok->user_id]);
});

it('awards points from the site settings', function () {
    Setting::set('rank_points', [7, 3]);
    Setting::set('rank_points_other', 1);

    $round = Round::factory()->ended()->create();
    foreach ([30, 20, 10] as $score) {
        Score::factory()->for($round)->create(['score' => $score]);
    }

    ranker()->finalize($round);

    expect(RoundResult::query()->orderBy('rank')->pluck('overall_points')->all())->toBe([7, 3, 1]);

    $winner = RoundResult::query()->where('rank', 1)->value('user_id');
    $all = OverallArchive::query()->where('user_id', $winner)->where('period_type', OverallPeriod::All)->sole();
    expect($all->points)->toBe(7)->and($all->rounds_played)->toBe(1);
});

it('finalizes only rounds that have ended', function () {
    $ended = Round::factory()->ended()->create();
    $live = Round::factory()->create();
    Score::factory()->for($ended)->create();

    expect(ranker()->finalizeDue())->toBe(1)
        ->and($ended->fresh()->finalized_at)->not->toBeNull()
        ->and($live->fresh()->finalized_at)->toBeNull()
        ->and(ranker()->finalizeDue())->toBe(0);
});

it('finalizes from the artisan command', function () {
    $ended = Round::factory()->ended()->create();

    $this->artisan('rounds:finalize')->expectsOutput('Finalized 1 round(s).')->assertSuccessful();
    expect($ended->fresh()->finalized_at)->not->toBeNull();
});

it('refuses to finalize a round that has not ended', function () {
    $live = Round::factory()->create();

    $this->artisan('rounds:finalize', ['--round' => $live->id])->assertFailed();
    $this->artisan('rounds:finalize', ['--round' => 999999])->assertFailed();
});

it('caches the leaderboard until the round is re-ranked', function () {
    $round = Round::factory()->ended()->create();
    Score::factory()->for($round)->create(['score' => 10]);
    ranker()->finalize($round);

    expect(ranker()->leaderboard($round))->toHaveCount(1)
        ->and(Cache::has($round->leaderboardCacheKey()))->toBeTrue();

    Score::factory()->for($round)->create(['score' => 20]);
    expect(ranker()->leaderboard($round))->toHaveCount(1);

    ranker()->recalculate($round);
    $board = ranker()->leaderboard($round);
    expect($board)->toHaveCount(2)->and($board[0]['score'])->toBe(20);
});

it('ranks first-solve games by who solved earliest and hides unsolved plays', function () {
    $round = Round::factory()->for(Game::factory()->ascending()->state(['config' => ['ranking' => 'first_solve']]))->ended()->create();
    $tiedFewer = Score::factory()->for($round)->create(['score' => 2, 'created_at' => now()->subMinutes(5)]);
    $earliest = Score::factory()->for($round)->create(['score' => 6, 'created_at' => now()->subMinutes(30)]);
    $tiedMore = Score::factory()->for($round)->create(['score' => 3, 'created_at' => now()->subMinutes(5)]);
    Score::factory()->for($round)->create(['score' => 0, 'created_at' => now()->subHour()]);

    ranker()->finalize($round);

    expect(finishingOrder($round))->toBe([$earliest->user_id, $tiedFewer->user_id, $tiedMore->user_id])
        ->and(ranker()->leaderboard($round)[0]['solved_at'])->toBe($earliest->created_at->toIso8601String())
        ->and(ranker()->pastWinners()[0]['first_solve'])->toBeTrue();
});

it('hides players who scored zero from the leaderboard and past winners', function () {
    $round = Round::factory()->ended()->create();
    $scored = Score::factory()->for($round)->create(['score' => 10]);
    Score::factory()->for($round)->create(['score' => 0]);
    ranker()->finalize($round);

    $empty = Round::factory()->ended()->create();
    Score::factory()->for($empty)->create(['score' => 0]);
    ranker()->finalize($empty);

    expect(array_column(ranker()->leaderboard($round), 'score'))->toBe([10])
        ->and(finishingOrder($round)[0])->toBe($scored->user_id)
        ->and(ranker()->leaderboard($empty))->toBe([])
        ->and(ranker()->pastWinners())->toHaveCount(1);
});

it('does not recalculate a round that is not finalized', function () {
    expect(ranker()->recalculate(Round::factory()->ended()->create()))->toBeFalse();
});

it('re-ranks finalized rounds when a player is approved or banned', function () {
    $round = Round::factory()->ended()->create();
    $approved = Score::factory()->for($round)->create(['score' => 10]);
    $pendingUser = User::factory()->create();
    Score::factory()->for($round)->for($pendingUser)->create(['score' => 50]);

    ranker()->finalize($round);
    expect(finishingOrder($round))->toBe([$approved->user_id]);

    // status is not mass assignable; the admin panel uses forceFill()->save() too.
    $pendingUser->forceFill(['status' => UserStatus::Approved, 'leaderboard_name' => 'late_joiner', 'approved_at' => now()])->save();
    expect(finishingOrder($round))->toBe([$pendingUser->id, $approved->user_id]);

    $pendingUser->forceFill(['status' => UserStatus::Banned])->save();
    expect(finishingOrder($round))->toBe([$approved->user_id])
        ->and(OverallArchive::query()->where('user_id', $pendingUser->id)->where('points', '>', 0)->exists())->toBeFalse();
});

it('ranks a game kept out of overall without giving points or rounds played', function () {
    Setting::set('rank_points', [7, 3]);
    $user = User::factory()->approved()->create();
    $separate = Round::factory()->for(Game::factory()->state(['counts_towards_overall' => false]))->ended()->create();
    $counted = Round::factory()->ended()->create();
    Score::factory()->for($separate)->for($user)->create();
    Score::factory()->for($counted)->for($user)->create();

    ranker()->finalize($separate);
    ranker()->finalize($counted);

    $allTime = OverallArchive::query()->where('user_id', $user->id)->where('period_type', OverallPeriod::All)->sole();

    expect(finishingOrder($separate))->toBe([$user->id])
        ->and(RoundResult::query()->where('round_id', $separate->id)->value('overall_points'))->toBe(0)
        ->and($allTime->points)->toBe(7)
        ->and($allTime->rounds_played)->toBe(1);
});

it('takes old points out of overall when a game is switched off, and puts them back', function () {
    Setting::set('rank_points', [7, 3]);
    $round = Round::factory()->ended()->create();
    $winner = Score::factory()->for($round)->create(['score' => 90])->user_id;
    $second = Score::factory()->for($round)->create(['score' => 10])->user_id;
    ranker()->finalize($round);

    $allTime = fn () => OverallArchive::query()->where('period_type', OverallPeriod::All)->pluck('points', 'user_id')->all();

    $round->game->update(['counts_towards_overall' => false]);

    expect($allTime())->toBe([])
        ->and(finishingOrder($round))->toBe([$winner, $second]);

    $round->game->update(['counts_towards_overall' => true]);

    expect($allTime())->toEqual([$winner => 7, $second => 3])
        ->and(finishingOrder($round))->toBe([$winner, $second]);
});

it('shows the board of a game kept out of overall without a points column', function () {
    $round = Round::factory()->for(Game::factory()->state(['counts_towards_overall' => false]))->ended()->create();
    $winner = Score::factory()->for($round)->create(['score' => 90])->user;
    ranker()->finalize($round);

    $this->get(route('leaderboards.show', $round->game))->assertOk()->assertSee($winner->name)->assertDontSee('Pts');

    $round->game->update(['counts_towards_overall' => true]);

    $this->get(route('leaderboards.show', $round->game))->assertOk()->assertSee('Pts');
});
