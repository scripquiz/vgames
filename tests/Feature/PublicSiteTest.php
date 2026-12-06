<?php

use App\Models\Game;
use App\Models\Round;
use App\Models\Score;
use App\Models\Setting;
use App\Models\User;
use App\Services\RoundRanker;

/** An ended round of $game with one ranked score by $user, already finalized. */
function finishedRoundFor(Game $game, User $user, array $attributes = []): Round
{
    $round = Round::factory()->for($game)->ended()->create($attributes);
    Score::factory()->for($round)->for($user)->create(['score' => 420]);
    app(RoundRanker::class)->finalize($round);

    return $round->fresh();
}

// Home

it('shows live games and the latest leaderboards on the home page', function () {
    $live = Game::factory()->create(['name' => 'Live Puzzle']);
    Round::factory()->for($live)->create();

    $player = User::factory()->approved()->create();
    finishedRoundFor(Game::factory()->create(['name' => 'Done Puzzle']), $player);

    $this->get('/')
        ->assertOk()
        ->assertSee('Live Puzzle')
        ->assertSee('Ends in')
        ->assertSee('Done Puzzle')
        ->assertSee($player->leaderboard_name);
});

it('tells visitors when nothing is running', function () {
    $this->get('/')->assertOk()->assertSee('No games are running right now');
});

it('hides inactive games from the home page', function () {
    Round::factory()->for(Game::factory()->create(['name' => 'Hidden Puzzle', 'active' => false]))->create();

    $this->get('/')->assertOk()->assertDontSee('Hidden Puzzle');
});

// Game page

it('picks the play mode for each kind of visitor', function (string $who, string $mode) {
    $game = Game::factory()->create();
    Round::factory()->for($game)->create();

    $user = match ($who) {
        'guest' => null,
        'approved' => User::factory()->approved()->create(),
        'pending' => User::factory()->create(),
    };
    if ($user) {
        $this->actingAs($user);
    }

    $this->get(route('games.show', $game))->assertOk()->assertViewHas('mode', $mode);
})->with([
    'guest' => ['guest', 'guest'],
    'approved player' => ['approved', 'ranked'],
    'pending player' => ['pending', 'practice'],
]);

it('falls back to practice when no round is live', function () {
    $game = Game::factory()->create();
    Round::factory()->for($game)->upcoming()->create();

    $this->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('mode', 'practice')
        ->assertViewHas('next', fn ($next) => $next !== null);
});

it('switches to practice once a player has used every attempt', function () {
    $game = Game::factory()->create(['attempts_per_round' => 1]);
    $round = Round::factory()->for($game)->create();
    $user = User::factory()->approved()->create();
    Score::factory()->for($round)->for($user)->create();

    $this->actingAs($user)->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('mode', 'practice')
        ->assertSee("You've used all your attempts", false);
});

it('returns 404 for an inactive game', function () {
    $game = Game::factory()->create(['active' => false]);

    $this->get(route('games.show', $game))->assertNotFound();
    $this->get(route('leaderboards.show', $game))->assertNotFound();
});

// Leaderboards

it('shows a game leaderboard only after its round ends', function () {
    $game = Game::factory()->create();
    $player = User::factory()->approved()->create();
    finishedRoundFor($game, $player);

    $this->get(route('leaderboards.show', $game))->assertOk()->assertSee($player->leaderboard_name);
});

it('hides a game leaderboard once its visibility window closes', function () {
    $game = Game::factory()->create();
    $player = User::factory()->approved()->create();
    finishedRoundFor($game, $player, ['leaderboard_until' => now()->subSecond()]);

    $this->get(route('leaderboards.show', $game))->assertOk()->assertDontSee($player->leaderboard_name);
});

it('renders the overall leaderboard for every period', function (?string $period) {
    $player = User::factory()->approved()->create();
    finishedRoundFor(Game::factory()->create(), $player);

    $this->get(route('leaderboards.index', array_filter(['period' => $period])))->assertOk();
})->with([null, 'week', 'month', 'all', 'nonsense']);

// Profile

it('shows a player their stats, bests and streaks', function () {
    $user = User::factory()->approved()->create();
    $game = Game::factory()->create(['name' => 'Streak Puzzle']);
    $today = now(config('vgames.site_timezone'));

    foreach ([2, 1] as $daysAgo) {
        finishedRoundFor($game, $user, [
            'play_date' => $today->copy()->subDays($daysAgo)->toDateString(),
            'starts_at' => now()->subDays($daysAgo + 1),
            'ends_at' => now()->subDays($daysAgo),
        ]);
    }
    Round::factory()->for($game)->create(['play_date' => $today->toDateString()]);

    $this->actingAs($user)->get('/profile')
        ->assertOk()
        ->assertViewHas('stats', fn ($stats) => $stats['rounds'] === 2 && $stats['wins'] === 2)
        ->assertViewHas('streaks', ['current' => 2, 'best' => 2])
        ->assertSee('Personal bests')
        ->assertSee('Streak Puzzle');
});

it('lets a player delete their account with their password', function () {
    $user = User::factory()->approved()->create(['password' => 'Secret-pass-123']);

    $this->actingAs($user)
        ->delete('/profile', ['current_password' => 'Secret-pass-123'])
        ->assertRedirect(route('home'))
        ->assertSessionHas('status', 'account-deleted');

    $this->assertGuest();
    expect($user->fresh()->trashed())->toBeTrue();
});

it('keeps the account when the password is wrong', function () {
    $user = User::factory()->approved()->create(['password' => 'Secret-pass-123']);

    $this->actingAs($user)
        ->delete('/profile', ['current_password' => 'wrong'])
        ->assertSessionHasErrorsIn('deleteAccount', 'current_password');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->trashed())->toBeFalse();
});

// Static pages and PWA

it('shows the default rules until an admin writes some', function () {
    $this->get('/rules')->assertOk()->assertSee('Practice mode is always available');

    Setting::set('rules', "First paragraph.\n\nSecond <b>paragraph</b>.");

    $this->get('/rules')
        ->assertOk()
        ->assertDontSee('Practice mode is always available')
        ->assertSee('First paragraph.')
        ->assertSee('Second &lt;b&gt;paragraph&lt;/b&gt;.', false);
});

it('serves the privacy and terms pages', function (string $path) {
    $this->get($path)->assertOk();
})->with(['/privacy', '/terms']);

it('ships a valid web app manifest', function () {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['start_url'])->toBe('/')
        ->and(collect($manifest['icons'])->pluck('src')->every(fn ($src) => is_file(public_path(ltrim($src, '/')))))->toBeTrue()
        ->and(is_file(public_path('sw.js')))->toBeTrue();
});
