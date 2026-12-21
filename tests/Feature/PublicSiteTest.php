<?php

use App\Games\Verifiers\NameSearchVerifier;
use App\Games\Verifiers\WordSearchVerifier;
use App\Models\Game;
use App\Models\Quiz;
use App\Models\Round;
use App\Models\Score;
use App\Models\Setting;
use App\Models\User;
use App\Services\RoundRanker;
use App\Support\Format;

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

it('leaves a game with nobody ranked out of the latest results', function () {
    $empty = Game::factory()->create(['name' => 'Empty Puzzle']);
    $round = Round::factory()->for($empty)->ended()->create();
    app(RoundRanker::class)->finalize($round);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Latest results')
        ->assertDontSee('Nobody was ranked');

    finishedRoundFor(Game::factory()->create(['name' => 'Done Puzzle']), User::factory()->approved()->create());

    $this->get('/')
        ->assertSee('Latest results')
        ->assertSee('Done Puzzle')
        ->assertDontSee(route('leaderboards.show', $empty));
});

it('tells visitors when no game is available', function () {
    $this->get('/')->assertOk()->assertSee('No games are available yet');
});

it('offers practice for a game with no round scheduled', function () {
    Game::factory()->create(['name' => 'Idle Puzzle']);

    $this->get('/')
        ->assertOk()
        ->assertSeeInOrder(['Practice open', 'Idle Puzzle', 'Not scheduled yet', 'Practise']);
});

it('lists live games first, then the soonest next round, then unscheduled games', function () {
    Game::factory()->create(['name' => 'Alpha Unscheduled']);
    $later = Game::factory()->create(['name' => 'Bravo Later']);
    Round::factory()->for($later)->between(now()->addDays(3), now()->addDays(3)->addHour())->create();
    Round::factory()->for(Game::factory()->create(['name' => 'Charlie Soon']))->upcoming()->create();
    Round::factory()->for(Game::factory()->create(['name' => 'Delta Live']))->create();

    $this->get('/')
        ->assertOk()
        ->assertSeeInOrder(['Delta Live', 'Charlie Soon', 'Live starts in', 'Bravo Later', 'Alpha Unscheduled']);
});

it('counts down to a round only within a week of its start', function (int $minutesPastAWeek, bool $countsDown) {
    $this->freezeSecond();
    $game = Game::factory()->create();
    $starts = now()->addWeek()->addMinutes($minutesPastAWeek);
    $round = Round::factory()->for($game)->between($starts, $starts->copy()->addHour())->create();

    foreach ([route('home'), route('games.show', $game)] as $url) {
        $response = $this->get($url)->assertOk();

        $countsDown
            ? $response->assertSee('data-countdown="'.$round->starts_at->toIso8601String().'"', false)
            : $response->assertDontSee('data-countdown="', false)->assertSee(Format::local($round->starts_at));
    }
})->with([
    'exactly a week away' => [0, true],
    'just over a week away' => [1, false],
]);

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

    $this->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('mode', $mode)
        ->assertSee('data-mode-banner data-mode="'.$mode.'"', false);
})->with([
    'logged out' => ['guest', 'practice'],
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

// Practice availability

it('keeps Practice open during a round when availability is always', function () {
    $game = Game::factory()->create(['practice_availability' => 'always']);
    Round::factory()->for($game)->create();
    $user = User::factory()->approved()->create();

    $this->actingAs($user)->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('practiceOpen', true)
        ->assertSee('data-mode-tabs', false);
});

it('hides Practice while a round is live and forces Live', function () {
    $game = Game::factory()->create(['practice_availability' => 'after_round']);
    Round::factory()->for($game)->create();
    $user = User::factory()->approved()->create();

    $this->actingAs($user)->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('practiceOpen', false)
        ->assertViewHas('mode', 'ranked')
        ->assertDontSee('data-mode-tabs', false);

    $this->actingAs($user)->get(route('games.show', ['game' => $game, 'mode' => 'practice']))
        ->assertRedirect(route('games.show', $game));
});

it('offers Practice again once the round has ended', function () {
    $game = Game::factory()->create(['practice_availability' => 'after_round']);
    Round::factory()->for($game)->upcoming()->create();

    $this->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('practiceOpen', true)
        ->assertViewHas('mode', 'practice');
});

it('never offers Practice when availability is off', function () {
    $game = Game::factory()->create(['practice_availability' => 'off']);

    $this->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('practiceBlocked', true)
        ->assertDontSee('data-game-mount', false);
});

it('tells a guest to register when Practice is hidden, linking other games only if one allows Practice', function () {
    $game = Game::factory()->create(['practice_availability' => 'after_round']);
    Round::factory()->for($game)->create();

    $this->get(route('games.show', $game))
        ->assertOk()
        ->assertSee('to participate in Live games')
        ->assertViewHas('otherPracticeGames', false)
        ->assertDontSee('Play other Practice games');

    Game::factory()->create(['practice_availability' => 'always']);

    $this->get(route('games.show', $game))
        ->assertViewHas('otherPracticeGames', true)
        ->assertSee('Play other Practice games');
});

it('tells a player who already participated to wait for the leaderboard', function () {
    $game = Game::factory()->create(['practice_availability' => 'after_round', 'attempts_per_round' => 1]);
    $round = Round::factory()->for($game)->create();
    $user = User::factory()->approved()->create();
    Score::factory()->for($round)->for($user)->create();

    $this->actingAs($user)->get(route('games.show', $game))
        ->assertOk()
        ->assertSee('You have already participated. The leaderboard will be available after the round ends.')
        ->assertDontSee('data-game-mount', false);
});

it('does not suggest practising to an unverified or pending player when Practice is hidden', function () {
    $game = Game::factory()->create(['practice_availability' => 'after_round']);
    Round::factory()->for($game)->create();

    $this->actingAs(User::factory()->create())->get(route('games.show', $game))
        ->assertOk()
        ->assertDontSee('you can practise', false)
        ->assertDontSee('data-game-mount', false);
});

it('lets a player with attempts left choose practice instead of Live', function () {
    $game = Game::factory()->create(['attempts_per_round' => 1]);
    Round::factory()->for($game)->create();
    $this->actingAs(User::factory()->approved()->create());

    $this->get(route('games.show', $game))
        ->assertOk()
        ->assertViewHas('mode', 'ranked')
        ->assertSee('data-mode-tabs', false);

    $this->get(route('games.show', ['game' => $game, 'mode' => 'practice']))
        ->assertOk()
        ->assertViewHas('mode', 'practice')
        ->assertSee('data-mode-banner data-mode="practice"', false)
        ->assertSee('data-mode-tabs', false)
        ->assertSee('data-attempts-left', false)
        ->assertDontSee('You get one attempt');
});

it('shows no mode choice to anyone who cannot play Live', function (string $who) {
    $game = Game::factory()->create(['attempts_per_round' => 1]);
    $round = Round::factory()->for($game)->create();

    if ($who !== 'guest') {
        $user = User::factory()->approved()->create();
        Score::factory()->for($round)->for($user)->create();
        $this->actingAs($user);
    }

    // Asking for Live by URL changes nothing.
    $this->get(route('games.show', ['game' => $game, 'mode' => 'ranked']))
        ->assertOk()
        ->assertViewHas('mode', 'practice')
        ->assertDontSee('data-mode-tabs', false);
})->with(['logged out' => 'guest', 'no attempts left' => 'spent']);

it('warns before the start only when a round allows a single attempt', function (int $attempts, bool $warned) {
    $game = Game::factory()->create(['attempts_per_round' => $attempts]);
    Round::factory()->for($game)->create();

    $this->actingAs(User::factory()->approved()->create());
    $response = $this->get(route('games.show', $game))->assertOk();

    $warned
        ? $response->assertSee('You get one attempt')
        : $response->assertDontSee('You get one attempt');
})->with([
    'one attempt' => [1, true],
    'several attempts' => [3, false],
]);

it('invites only logged-out visitors to sign up', function (bool $live) {
    $game = Game::factory()->create();
    if ($live) {
        Round::factory()->for($game)->create();
    }
    $message = 'Sign up to compete against other players';

    $this->get(route('games.show', $game))->assertOk()->assertSeeText($message);

    $this->actingAs(User::factory()->approved()->create())
        ->get(route('games.show', $game))
        ->assertOk()
        ->assertDontSeeText('Sign up');
})->with(['live round' => true, 'practice only' => false]);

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

it('links only games with a currently visible board from the leaderboards index', function () {
    $player = User::factory()->approved()->create();
    $visible = Game::factory()->create(['name' => 'Visible Game']);
    $expired = Game::factory()->create(['name' => 'Expired Game']);
    $empty = Game::factory()->create(['name' => 'Empty Game']);
    $unranked = Game::factory()->create(['name' => 'Unranked Game']);
    finishedRoundFor($visible, $player);
    app(RoundRanker::class)->finalize(Round::factory()->for($unranked)->ended()->create());
    finishedRoundFor($expired, $player, ['leaderboard_until' => now()->subSecond()]);

    $this->get(route('leaderboards.index'))
        ->assertOk()
        ->assertSee(route('leaderboards.show', $visible), false)
        ->assertDontSee(route('leaderboards.show', $expired), false)
        ->assertDontSee(route('leaderboards.show', $empty), false)
        ->assertDontSee(route('leaderboards.show', $unranked), false);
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

it('lists two rounds of one game on the same day separately', function () {
    $user = User::factory()->approved()->create();
    $game = Game::factory()->create(['name' => 'Twice Daily']);
    $day = now(config('vgames.site_timezone'))->subDay()->toDateString();

    foreach ([6, 3] as $hoursAgo) {
        finishedRoundFor($game, $user, [
            'play_date' => $day,
            'starts_at' => now()->subHours($hoursAgo + 2),
            'ends_at' => now()->subHours($hoursAgo),
        ]);
    }

    $this->actingAs($user)->get('/profile')
        ->assertOk()
        ->assertViewHas('history', fn ($history) => $history->count() === 2);

    expect(app(RoundRanker::class)->pastWinners())->toHaveCount(2);
});

it('shows every live round on home, including two of the same game', function () {
    $twice = Game::factory()->create(['name' => 'Twice Daily']);
    $other = Game::factory()->create(['name' => 'Other Game']);

    foreach ([$twice, $twice, $other] as $offset => $game) {
        Round::factory()->create([
            'game_id' => $game->id,
            'play_date' => now(config('vgames.site_timezone'))->toDateString(),
            'starts_at' => now()->subHour()->addMinutes($offset * 10),
            'ends_at' => now()->addHours(2),
        ]);
    }

    $this->get('/')
        ->assertOk()
        ->assertViewHas('games', fn ($games) => $games->where('isLive', true)->count() === 3);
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
    $this->get('/rules')->assertOk()->assertSee('Each game decides when Practice is offered');

    Setting::set('rules', "First paragraph.\n\nSecond <b>paragraph</b>.");

    $this->get('/rules')
        ->assertOk()
        ->assertDontSee('Each game decides when Practice is offered')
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

it('gives unranked play a different puzzle and keeps the round seed off the page', function (string $slug, string $verifier) {
    $game = Game::factory()->create(['slug' => $slug, 'verifier' => $verifier]);
    $round = Round::factory()->for($game)->create();
    $check = app($verifier);

    foreach ([null, User::factory()->approved()->create()] as $user) {
        if ($user) {
            $this->actingAs($user);
        }

        $response = $this->get(route('games.show', $game))->assertOk()->assertDontSee($round->seed);

        expect($check->puzzleKey($response->viewData('practiceSeed')))->not->toBe($check->puzzleKey($round->seed));
    }
})->with([
    'word search' => ['word-search', WordSearchVerifier::class],
    'name search' => ['name-search', NameSearchVerifier::class],
]);

it('shows a How to play info icon only for games that have a guide', function () {
    $withGuide = Game::factory()->create(['slug' => 'name-search', 'active' => true]);
    $without = Game::factory()->create(['slug' => 'no-guide-game', 'active' => true]);

    $this->get(route('games.show', $withGuide))
        ->assertOk()
        ->assertSee('aria-label="How to play"', false)
        ->assertSee('10 points per letter');

    $this->get(route('games.show', $without))
        ->assertOk()
        ->assertDontSee('aria-label="How to play"', false);
});

it('shows a Practice-off game on the home page only once it has a round, and hides it with none', function () {
    Round::factory()->for(Game::factory()->create(['name' => 'Open Puzzle']))->upcoming()->create();
    Round::factory()->for(Game::factory()->create(['name' => 'Closed Puzzle', 'practice_availability' => 'off']))->upcoming()->create();
    Round::factory()->for(Game::factory()->create(['name' => 'Running Puzzle', 'practice_availability' => 'off']))->create();
    Game::factory()->create(['name' => 'Empty Puzzle', 'practice_availability' => 'off']);

    $this->get('/')
        ->assertOk()
        ->assertSee('Open Puzzle')
        ->assertSee('Running Puzzle')
        ->assertSee('Closed Puzzle')
        ->assertDontSee('Empty Puzzle')
        ->assertSee('Practice open');
});

it('says the game is unavailable when it has no live round and Practice is off', function () {
    $game = Game::factory()->create(['practice_availability' => 'off']);
    Game::factory()->create();
    Round::factory()->for($game)->upcoming()->create();

    $this->get(route('games.show', $game))
        ->assertOk()
        ->assertSee('This game is not available right now. Come back when the next round starts.')
        ->assertSee('Play other games.')
        ->assertDontSee('data-game-mount', false)
        ->assertDontSee('to participate in Live games');
});

// Social previews

it('uses a game\'s own social preview image when it has one, and the site image otherwise', function () {
    $flipAndPair = Game::factory()->create(['slug' => 'flip-and-pair']);
    $plain = Game::factory()->create(['slug' => 'no-preview-image']);

    $this->get(route('games.show', $flipAndPair))
        ->assertOk()
        ->assertSee('<meta property="og:image" content="'.asset('images/og-flip-and-pair.png').'">', false)
        ->assertSee('<meta name="twitter:image" content="'.asset('images/og-flip-and-pair.png').'">', false);

    $this->get(route('games.show', $plain))
        ->assertOk()
        ->assertSee('<meta property="og:image" content="'.asset('images/og-image.png').'">', false);
});

it('shows the quiz subject on home cards, and in brackets on today rows and latest results', function () {
    $quiz = Quiz::factory()->create(['subject' => 'Bible']);
    $game = Game::factory()->create(['name' => 'Tamil Quiz', 'slug' => 'tamil-quiz']);
    Round::factory()->for($game)->create(['puzzle_id' => $quiz->id]);
    finishedRoundFor($game, User::factory()->approved()->create(), ['puzzle_id' => $quiz->id]);

    $this->get('/')
        ->assertOk()
        ->assertSee('<p class="game-card-subject">Bible</p>', false)
        ->assertSee('Tamil Quiz (Bible)');
});

it('shows no brackets on home when the quiz has no subject', function () {
    $quiz = Quiz::factory()->create(['subject' => null]);
    $game = Game::factory()->create(['name' => 'Tamil Quiz', 'slug' => 'tamil-quiz']);
    Round::factory()->for($game)->create(['puzzle_id' => $quiz->id]);

    $this->get('/')->assertOk()->assertDontSee('Tamil Quiz (');
});

// Dark mode

it('sets the theme before the styles load and offers a switch', function () {
    $this->get('/')
        ->assertOk()
        ->assertSeeInOrder(["localStorage.getItem('vgames-theme')", 'rel="stylesheet"', 'data-theme-toggle'], false);
});

it('renders the maintenance page with the saved theme', function () {
    $this->view('errors.503')->assertSee("localStorage.getItem('vgames-theme')", false);
});
