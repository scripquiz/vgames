<?php

use App\Enums\QuizClashStatus;
use App\Models\Game;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Models\User;
use Database\Seeders\GamesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    Cache::flush();
    $this->seed(GamesSeeder::class);
});

/**
 * A finished game that started $minutesAgo, with $count ranked players named "Player N".
 */
function finishedClashWithPlayers(int $minutesAgo, int $count): QuizClashSession
{
    $session = QuizClashSession::factory()->withQuestions()->startingAt(now()->subMinutes($minutesAgo))
        ->create(['status' => QuizClashStatus::Finished, 'finished_at' => now(), 'title' => 'Christmas Clash']);

    foreach (range(1, $count) as $rank) {
        QuizClashPlayer::factory()->create([
            'quiz_clash_session_id' => $session->id,
            'user_id' => User::factory()->approved()->create(['leaderboard_name' => "Player {$rank}"])->id,
            'score' => 1000 - $rank,
            'rank' => $rank,
        ]);
    }

    return $session;
}

it('shows every ranked player of the latest game, long after it ended', function () {
    finishedClashWithPlayers(60 * 24, 7);

    $this->get(route('leaderboards.show', 'quiz-clash'))
        ->assertOk()
        ->assertSee('Christmas Clash')
        ->assertSeeInOrder(['Player 1', 'Player 6', 'Player 7'])
        ->assertDontSee('Play now');
});

it('links the home card and the leaderboards list to the Quiz Clash board', function () {
    finishedClashWithPlayers(60, 2);
    $boardUrl = route('leaderboards.show', 'quiz-clash');

    $this->get(route('home'))->assertOk()->assertSee($boardUrl);
    $this->get(route('leaderboards.index'))->assertOk()->assertSee($boardUrl);
});

it('hides players who scored zero', function () {
    $session = finishedClashWithPlayers(60, 2);
    QuizClashPlayer::query()->where('quiz_clash_session_id', $session->id)->where('rank', 2)->update(['score' => 0]);

    $this->get(route('leaderboards.show', 'quiz-clash'))
        ->assertOk()
        ->assertSee('Player 1')
        ->assertDontSee('Player 2');
});

it('leaves the board off the leaderboards list when every player scored zero', function () {
    $session = finishedClashWithPlayers(60, 2);
    QuizClashPlayer::query()->where('quiz_clash_session_id', $session->id)->update(['score' => 0]);

    $this->get(route('leaderboards.index'))->assertOk()->assertDontSee(route('leaderboards.show', 'quiz-clash'));
});

it('says when the results are hidden', function () {
    finishedClashWithPlayers(60, 2)->forceFill(['hidden_at' => now()])->save();

    $this->get(route('leaderboards.show', 'quiz-clash'))
        ->assertOk()
        ->assertSee('The results of this game are hidden.')
        ->assertDontSee('Player 1');
    $this->get(route('leaderboards.index'))->assertDontSee(route('leaderboards.show', 'quiz-clash'));
});

it('clears the board once the next game starts and offers to play it', function () {
    finishedClashWithPlayers(60, 2);
    QuizClashSession::factory()->withQuestions()->startingAt(now()->subMinute())->create();

    $this->get(route('leaderboards.show', 'quiz-clash'))
        ->assertOk()
        ->assertDontSee('Player 1')
        ->assertSee('A Quiz Clash is on now.')
        ->assertSee('Play now');
});

it('offers to play while the lobby is open', function () {
    finishedClashWithPlayers(60, 2);
    QuizClashSession::factory()->withQuestions()->startingAt(now()->addMinutes(2))->create();

    $this->get(route('leaderboards.show', 'quiz-clash'))
        ->assertOk()
        ->assertSee('Player 1')
        ->assertSee('Play now');
});

it('is unavailable while Quiz Clash is switched off', function () {
    finishedClashWithPlayers(60, 2);
    Game::query()->where('slug', 'quiz-clash')->update(['active' => false]);

    $this->get(route('leaderboards.show', 'quiz-clash'))->assertNotFound();
});
