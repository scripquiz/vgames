<?php

use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\Score;
use App\Models\SlidePicture;
use App\Models\User;
use Illuminate\Testing\TestResponse;

function liveGame(array $attributes = []): Game
{
    $game = Game::factory()->create($attributes);
    Round::factory()->for($game)->create();

    return $game;
}

function startPlay(Game $game): TestResponse
{
    return test()->postJson(route('play.start'), ['game' => $game->slug]);
}

it('starts a ranked attempt for an approved player', function () {
    $game = liveGame(['attempts_per_round' => 3]);
    $user = User::factory()->approved()->create();

    $response = $this->actingAs($user)->postJson(route('play.start'), ['game' => $game->slug]);

    $response->assertCreated()
        ->assertJsonPath('mode', 'ranked')
        ->assertJsonPath('attempts_left', 2)
        ->assertJsonStructure(['session_id', 'token', 'seed', 'puzzle_id', 'layout_seed', 'config', 'ends_at']);

    expect(strlen($response->json('token')))->toBe(40)
        ->and(PlaySession::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('gives each attempt the round seed and its own layout seed', function () {
    $game = liveGame(['attempts_per_round' => 3]);
    $this->actingAs(User::factory()->approved()->create());

    $first = startPlay($game)->assertCreated();
    $second = startPlay($game)->assertCreated();

    expect($first->json('seed'))->toBe($second->json('seed'))
        ->and($first->json('layout_seed'))->not->toBe($second->json('layout_seed'))
        ->and(PlaySession::query()->pluck('seed')->all())
        ->toEqualCanonicalizing([$first->json('layout_seed'), $second->json('layout_seed')]);
});

it('lets a player awaiting approval start an attempt', function () {
    $game = liveGame();

    $this->actingAs(User::factory()->create());

    startPlay($game)->assertCreated();
});

it('refuses logged-out visitors', function () {
    $game = liveGame();

    startPlay($game)->assertUnauthorized();
    $this->postJson(route('play.submit'), ['token' => str_repeat('a', 40), 'score' => 10, 'duration_ms' => 1000])
        ->assertUnauthorized();

    expect(PlaySession::query()->count())->toBe(0);
});

it('refuses to start a game that is not live', function () {
    $game = Game::factory()->create();
    Round::factory()->for($game)->upcoming()->create();
    $this->actingAs(User::factory()->approved()->create());

    startPlay($game)->assertNotFound();
});

it('refuses players with an unverified email', function () {
    $game = liveGame();

    $this->actingAs(User::factory()->unverified()->create());

    startPlay($game)->assertForbidden();
});

it('stops when the attempts are used up', function () {
    $game = liveGame(['attempts_per_round' => 2]);
    $this->actingAs(User::factory()->approved()->create());

    startPlay($game)->assertCreated()->assertJsonPath('attempts_left', 1);
    startPlay($game)->assertCreated()->assertJsonPath('attempts_left', 0);
    startPlay($game)->assertStatus(429)->assertJsonPath('attempts_left', 0);
});

it('rate limits starts per minute', function () {
    config(['vgames.play.start_per_minute' => 2]);
    $game = liveGame(['attempts_per_round' => 10]);
    $this->actingAs(User::factory()->approved()->create());

    startPlay($game)->assertCreated();
    startPlay($game)->assertCreated();
    startPlay($game)->assertStatus(429)->assertJsonMissingPath('attempts_left');
});

it('accepts a submitted score without revealing a rank', function () {
    $game = liveGame();
    $round = $game->rounds()->first();
    Score::factory()->for($round)->create(['score' => 500]);

    $this->actingAs(User::factory()->approved()->create());
    $token = startPlay($game)->json('token');

    $this->postJson(route('play.submit'), ['token' => $token, 'score' => 900, 'duration_ms' => 1000])
        ->assertCreated()
        ->assertJsonPath('score', 900)
        ->assertJsonPath('status', 'accepted')
        ->assertJsonPath('ranked', true)
        ->assertJsonMissingPath('rank');

    expect(Score::query()->where('round_id', $round->id)->count())->toBe(2);
});

it('does not rank a player awaiting approval', function () {
    $game = liveGame();
    $this->actingAs(User::factory()->create());
    $token = startPlay($game)->json('token');

    $this->postJson(route('play.submit'), ['token' => $token, 'score' => 900, 'duration_ms' => 1000])
        ->assertCreated()
        ->assertJsonPath('ranked', false);

    expect(Score::query()->sole()->score)->toBe(900);
});

it('accepts each token only once', function () {
    $game = liveGame();
    $this->actingAs(User::factory()->approved()->create());
    $token = startPlay($game)->json('token');

    $payload = ['token' => $token, 'score' => 10, 'duration_ms' => 1000];
    $this->postJson(route('play.submit'), $payload)->assertCreated();
    $this->postJson(route('play.submit'), $payload)->assertStatus(409);
});

it('rejects a token from another player', function () {
    $game = liveGame();
    $this->actingAs(User::factory()->approved()->create());
    $token = startPlay($game)->json('token');

    $this->actingAs(User::factory()->approved()->create())
        ->postJson(route('play.submit'), ['token' => $token, 'score' => 10, 'duration_ms' => 1000])
        ->assertNotFound();
});

it('closes submissions after the grace period', function () {
    $game = liveGame();
    $round = $game->rounds()->first();
    $this->actingAs(User::factory()->approved()->create());
    $token = startPlay($game)->json('token');

    $this->travelTo($round->ends_at->copy()->addSeconds(121));

    $this->postJson(route('play.submit'), ['token' => $token, 'score' => 10, 'duration_ms' => 1000])
        ->assertStatus(410);
});

it('still accepts a submission inside the grace period', function () {
    $game = liveGame();
    $round = $game->rounds()->first();
    $this->actingAs(User::factory()->approved()->create());
    $token = startPlay($game)->json('token');

    $this->travelTo($round->ends_at->copy()->addSeconds(60));

    $this->postJson(route('play.submit'), ['token' => $token, 'score' => 10, 'duration_ms' => 1000])
        ->assertCreated();
});

it('flags a duration longer than the time since start', function () {
    $game = liveGame();
    $this->actingAs(User::factory()->approved()->create());
    $token = startPlay($game)->json('token');

    $this->postJson(route('play.submit'), ['token' => $token, 'score' => 10, 'duration_ms' => 600000])
        ->assertCreated()
        ->assertJsonPath('status', 'under_review');

    $score = Score::query()->sole();
    expect($score->flagged)->toBeTrue()
        ->and($score->flag_reason)->toContain('Claimed 600000ms');
});

it('rejects an oversized payload', function () {
    config(['vgames.play.max_payload_bytes' => 100]);
    $game = liveGame();
    $this->actingAs(User::factory()->approved()->create());
    $token = startPlay($game)->json('token');

    $this->postJson(route('play.submit'), [
        'token' => $token,
        'score' => 10,
        'duration_ms' => 1000,
        'moves' => array_fill(0, 50, 'up'),
    ])->assertStatus(413);
});

it('sends the round picture with a Slide Puzzle attempt', function () {
    $picture = SlidePicture::factory()->create(['title' => 'Noah']);
    $game = Game::factory()->create(['slug' => 'slide-puzzle']);
    Round::factory()->for($game)->create(['puzzle_id' => $picture->id]);
    $this->actingAs(User::factory()->approved()->create());

    startPlay($game)->assertCreated()
        ->assertJsonPath('config.picture.id', $picture->id)
        ->assertJsonPath('config.picture.title', 'Noah');
});
