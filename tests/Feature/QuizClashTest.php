<?php

use App\Enums\QuizClashQuestionType;
use App\Enums\QuizClashStatus;
use App\Enums\Role;
use App\Exceptions\QuizClashException;
use App\Filament\Resources\QuizClashSessions\Pages\CreateQuizClashSession;
use App\Filament\Resources\QuizClashSessions\Pages\EditQuizClashSession;
use App\Filament\Resources\QuizClashSessions\Pages\ListQuizClashSessions;
use App\Filament\Resources\QuizClashSessions\Schemas\QuizClashSessionForm;
use App\Models\QuizClashLeave;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashQuestion;
use App\Models\QuizClashSession;
use App\Models\User;
use App\Services\QuizClashEngine;
use App\Support\QuizClashSpreadsheet;
use Database\Seeders\GamesSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    Cache::flush();
    $this->engine = app(QuizClashEngine::class);
    $this->start = now()->addMinutes(3);
    $this->session = QuizClashSession::factory()->withQuestions()->startingAt($this->start)->create();
});

function clashPlayer(QuizClashSession $session, array $attrs = []): QuizClashPlayer
{
    return QuizClashPlayer::factory()->create(['quiz_clash_session_id' => $session->id, 'user_id' => User::factory()->approved()->create()->id] + $attrs);
}

it('opens the lobby 5 minutes early and rejects joins before that', function () {
    $user = User::factory()->approved()->create();
    $early = QuizClashSession::factory()->startingAt(now()->addMinutes(30))->create();

    expect(fn () => $this->engine->join($early, $user))->toThrow(QuizClashException::class);
    expect($this->engine->join($this->session, $user)->user_id)->toBe($user->id);
});

it('keeps the seat on a rejoin and never exceeds the seat limit', function () {
    $this->session->update(['max_players' => 2]);
    [$a, $b, $c] = User::factory()->approved()->count(3)->create();

    $first = $this->engine->join($this->session, $a);
    $this->engine->join($this->session, $b);

    expect($this->engine->join($this->session, $a)->id)->toBe($first->id);
    expect(fn () => $this->engine->join($this->session, $c))->toThrow(QuizClashException::class, 'Game full.');
    expect($this->engine->playerCount($this->session))->toBe(2);
});

it('allows joining until question 4 starts and not after', function () {
    $q3 = $this->start->copy()->addSeconds(2 * 72 + 30);
    $q4 = $this->start->copy()->addSeconds(3 * 72);

    expect($this->engine->join($this->session, User::factory()->approved()->create(), $q3))->toBeInstanceOf(QuizClashPlayer::class);
    expect(fn () => $this->engine->join($this->session, User::factory()->approved()->create(), $q4))->toThrow(QuizClashException::class);
});

it('scores 100 plus seconds remaining and 0 for a wrong answer', function () {
    $fast = clashPlayer($this->session);
    $wrong = clashPlayer($this->session);

    $at = $this->start->copy()->addSeconds(10);
    expect($this->engine->answer($this->session, $fast, 1, 1, $at)['points'])->toBe(140)
        ->and($this->engine->answer($this->session, $wrong, 1, 0, $at)['points'])->toBe(0);
    expect($fast->fresh()->score)->toBe(140);
});

it('rejects duplicate and late answers', function () {
    $player = clashPlayer($this->session);
    $at = $this->start->copy()->addSeconds(5);

    $this->engine->answer($this->session, $player, 1, 1, $at);
    expect(fn () => $this->engine->answer($this->session, $player, 1, 0, $at))->toThrow(QuizClashException::class, 'already answered');
    expect(fn () => $this->engine->answer($this->session, $player, 2, 1, $at))->toThrow(QuizClashException::class);
    expect(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, 1, $this->start->copy()->addSeconds(53)))->toThrow(QuizClashException::class);
});

it('locks a question at 0 points once the player leaves the page during it', function () {
    $player = clashPlayer($this->session);
    $at = $this->start->copy()->addSeconds(10);

    expect($this->engine->leave($this->session, $player, 1, $at))->toBeTrue()
        ->and($this->engine->leave($this->session, $player, 1, $at))->toBeTrue();
    expect(fn () => $this->engine->answer($this->session, $player, 1, 1, $at))->toThrow(QuizClashException::class, QuizClashEngine::LEFT_MESSAGE);
    expect($player->leaves()->count())->toBe(1)
        ->and($player->answers()->count())->toBe(0)
        ->and($player->fresh()->score)->toBe(0);

    expect($this->engine->answer($this->session, $player, 2, 1, $this->start->copy()->addSeconds(72 + 10))['points'])->toBe(140);
});

it('locks the question when the answer itself reports a leave', function () {
    $player = clashPlayer($this->session);

    expect(fn () => $this->engine->answer($this->session, $player, 1, 1, $this->start->copy()->addSeconds(10), left: true))->toThrow(QuizClashException::class, QuizClashEngine::LEFT_MESSAGE);
    expect($this->engine->hasLeft($player, 1))->toBeTrue()
        ->and($player->fresh()->score)->toBe(0);
});

it('ignores a leave after answering, for another question, or once the question is closed', function () {
    $answered = clashPlayer($this->session);
    $other = clashPlayer($this->session);
    $at = $this->start->copy()->addSeconds(10);
    $this->engine->answer($this->session, $answered, 1, 1, $at);

    expect($this->engine->leave($this->session, $answered, 1, $at))->toBeFalse()
        ->and($this->engine->leave($this->session, $other, 2, $at))->toBeFalse()
        ->and($this->engine->leave($this->session, $other, 1, $this->start->copy()->addSeconds(53)))->toBeFalse()
        ->and($this->engine->leave($this->session, $other, 1, $this->start->copy()->subSecond()))->toBeFalse();
    expect($answered->fresh()->score)->toBe(140)
        ->and(QuizClashLeave::count())->toBe(0);
});

it('serves leave through the endpoint and reports it in the question and results state', function () {
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);
    $this->travelTo($this->start->copy()->addSeconds(10));

    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('my_left', false);
    $this->postJson(route('quiz-clash.leave'), ['position' => 1])->assertOk()->assertJson(['recorded' => true]);
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('my_left', true)->assertJsonPath('answered', false);
    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'choice' => 1])->assertStatus(409)->assertJsonPath('reason', 'left');

    $this->travelTo($this->start->copy()->addSeconds(53));
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('my_left', true)->assertJsonPath('my_answer', null);
});

it('blocks guests from the leave endpoint', function () {
    $this->postJson(route('quiz-clash.leave'), ['position' => 1])->assertUnauthorized();
});

function clashFirstQuestionAs(QuizClashSession $session, array $attrs): void
{
    $session->questions()->where('position', 1)->first()->update($attrs);
    Cache::flush();
}

it('scores true or false questions like a normal choice', function () {
    clashFirstQuestionAs($this->session, ['type' => QuizClashQuestionType::TrueFalse, 'options' => ['True', 'False'], 'correct_index' => 0]);
    $at = $this->start->copy()->addSeconds(10);

    expect($this->engine->answer($this->session, clashPlayer($this->session), 1, 0, $at)['points'])->toBe(140)
        ->and($this->engine->answer($this->session, clashPlayer($this->session), 1, 1, $at)['points'])->toBe(0);
    expect(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, 2, $at))->toThrow(QuizClashException::class);
});

it('scores an order question only when every item is in place and rejects partial orders', function () {
    clashFirstQuestionAs($this->session, ['type' => QuizClashQuestionType::Order, 'options' => ['Genesis', 'Exodus', 'Leviticus', 'Numbers'], 'correct_index' => 0]);
    $at = $this->start->copy()->addSeconds(10);

    expect($this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [0, 1, 2, 3])['points'])->toBe(140)
        ->and($this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [1, 0, 2, 3])['points'])->toBe(0);
    expect(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [0, 0, 1, 2]))->toThrow(QuizClashException::class, 'Put all items in order.')
        ->and(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [0, 1, 2]))->toThrow(QuizClashException::class, 'Put all items in order.');
});

it('sends order items shuffled with no options and reveals the correct order after', function () {
    clashFirstQuestionAs($this->session, ['type' => QuizClashQuestionType::Order, 'options' => ['Genesis', 'Exodus', 'Leviticus', 'Numbers'], 'correct_index' => 0]);
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);

    $this->travelTo($this->start->copy()->addSeconds(5));
    $question = $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('question.type', 'order')->json('question');

    expect($question['options'])->toBe([])
        ->and(collect($question['items'])->pluck('index')->sort()->values()->all())->toBe([0, 1, 2, 3])
        ->and(collect($question['items'])->pluck('index')->all())->not->toBe([0, 1, 2, 3]);

    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'order' => [0, 1, 2, 3]])->assertOk();
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('my_order', [0, 1, 2, 3]);

    $this->travelTo($this->start->copy()->addSeconds(53));
    $this->getJson(route('quiz-clash.state'))
        ->assertJsonPath('reveal.correct_order', [0, 1, 2, 3])
        ->assertJsonPath('my_answer.order', [0, 1, 2, 3])
        ->assertJsonPath('my_answer.points', 145);
});

it('maps the form fields of each question type to the stored record', function () {
    expect(QuizClashSessionForm::toRecordData(['type' => 'true_false', 'option_1' => '', 'option_2' => '', 'correct' => 1]))
        ->toMatchArray(['type' => 'true_false', 'options' => ['True', 'False'], 'correct_index' => 1])
        ->and(QuizClashSessionForm::toRecordData(['type' => 'order', 'option_1' => 'A', 'option_2' => 'B', 'option_3' => 'C', 'option_4' => 'D', 'correct' => 3]))
        ->toMatchArray(['type' => 'order', 'options' => ['A', 'B', 'C', 'D'], 'correct_index' => 0]);
});

it('imports true or false and order rows from the type column', function () {
    $rows = [',Q1,,,,,2,,true_false', ',Q2,A,B,C,D,,,order', ...array_slice(clashRows(), 2)];
    $header = 'title,question,option_1,option_2,option_3,option_4,correct,explanation,type';

    expect(QuizClashSpreadsheet::import($this->session, clashCsv($rows, $header), 'csv'))->toBe([]);

    $questions = $this->session->questions()->orderBy('position')->get();
    expect($questions[0]->type)->toBe(QuizClashQuestionType::TrueFalse)
        ->and($questions[0]->options)->toBe(['True', 'False'])
        ->and($questions[0]->correct_index)->toBe(1)
        ->and($questions[1]->type)->toBe(QuizClashQuestionType::Order)
        ->and($questions[2]->type)->toBe(QuizClashQuestionType::Choice);

    $bad = QuizClashSpreadsheet::parse(clashCsv([',Q1,A,B,C,D,1,,picture'], $header), 'csv');
    expect(implode(' ', $bad['errors']))->toContain('Row 2: type must be');
});

it('scores a pick all question only for the exact set and rejects empty or bad picks', function () {
    clashFirstQuestionAs($this->session, ['type' => QuizClashQuestionType::PickAll, 'options' => ['Matthew', 'Acts', 'John', 'Romans'], 'correct_index' => 0, 'correct_indexes' => [0, 2]]);
    $at = $this->start->copy()->addSeconds(10);

    expect($this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [2, 0])['points'])->toBe(140)
        ->and($this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [0])['points'])->toBe(0)
        ->and($this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [0, 1, 2])['points'])->toBe(0);
    expect(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, []))->toThrow(QuizClashException::class, 'Pick at least one option.')
        ->and(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [0, 0]))->toThrow(QuizClashException::class, 'Pick at least one option.')
        ->and(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, [4]))->toThrow(QuizClashException::class, 'Pick at least one option.');
});

it('reveals every correct option of a pick all question', function () {
    clashFirstQuestionAs($this->session, ['type' => QuizClashQuestionType::PickAll, 'options' => ['Matthew', 'Acts', 'John', 'Romans'], 'correct_index' => 0, 'correct_indexes' => [0, 2]]);
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);

    $this->travelTo($this->start->copy()->addSeconds(5));
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('question.type', 'pick_all');
    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'order' => [2, 0]])->assertOk();

    $this->travelTo($this->start->copy()->addSeconds(53));
    $this->getJson(route('quiz-clash.state'))
        ->assertJsonPath('reveal.correct_indexes', [0, 2])
        ->assertJsonPath('my_answer.order', [0, 2])
        ->assertJsonPath('my_answer.points', 145);
});

it('maps, imports, exports and copies the correct set of a pick all question', function () {
    expect(QuizClashSessionForm::toRecordData(['type' => 'pick_all', 'option_1' => 'A', 'option_2' => 'B', 'option_3' => 'C', 'option_4' => 'D', 'correct' => 0, 'correct_set' => ['2', '0']]))
        ->toMatchArray(['type' => 'pick_all', 'correct_index' => 0, 'correct_indexes' => [0, 2]])
        ->not->toHaveKey('correct_set');

    $header = 'title,question,option_1,option_2,option_3,option_4,correct,explanation,type';
    $rows = [',Q1,A,B,C,D,"1,3",,pick_all', ...array_slice(clashRows(), 1)];
    expect(QuizClashSpreadsheet::import($this->session, clashCsv($rows, $header), 'csv'))->toBe([]);

    $question = $this->session->questions()->where('position', 1)->first();
    expect($question->type)->toBe(QuizClashQuestionType::PickAll)
        ->and($question->correct_indexes)->toBe([0, 2])
        ->and($question->correct_index)->toBe(0);

    $path = tempnam(sys_get_temp_dir(), 'qc').'.xlsx';
    file_put_contents($path, QuizClashSpreadsheet::export($this->session));
    expect(QuizClashSpreadsheet::parse($path, 'xlsx')['questions'][0])->toMatchArray(['correct_set' => ['0', '2']]);

    expect($this->session->duplicate('Copy', now()->addDay())->questions()->where('position', 1)->first()->correct_indexes)->toBe([0, 2]);

    foreach (['1,1', '5', ''] as $correct) {
        $bad = QuizClashSpreadsheet::parse(clashCsv([",Q1,A,B,C,D,\"{$correct}\",,pick_all"], $header), 'csv');
        expect(implode(' ', $bad['errors']))->toContain('Row 2: correct must list 1 to 4 different options');
    }
});

it('scores a match question only when all four pairs are right and rejects partial matches', function () {
    clashFirstQuestionAs($this->session, QuizClashQuestion::factory()->matchPairs()->make()->only(['type', 'options', 'matches', 'correct_index']));
    $at = $this->start->copy()->addSeconds(10);
    $right = $this->session->questions()->where('position', 1)->first()->correctMatching();
    $oneSwap = [$right[1], $right[0], $right[2], $right[3]];

    expect($this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, $right)['points'])->toBe(140)
        ->and($this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, $oneSwap)['points'])->toBe(0);

    foreach ([[0, 1, 2], [0, 0, 1, 2], [0, 1, 2, 4]] as $picks) {
        expect(fn () => $this->engine->answer($this->session, clashPlayer($this->session), 1, null, $at, $picks))->toThrow(QuizClashException::class, 'Match all 4 pairs.');
    }
});

it('hides the pairs of a match question until the round closes', function () {
    clashFirstQuestionAs($this->session, QuizClashQuestion::factory()->matchPairs()->make()->only(['type', 'options', 'matches', 'correct_index']));
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);

    $this->travelTo($this->start->copy()->addSeconds(5));
    $response = $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('question.type', 'match')->assertJsonMissingPath('question.matches');
    $question = $response->json('question');
    expect($response->getContent())->not->toContain('correct_matches')
        ->and($question['options'])->toBe(['Noah', 'David', 'Moses', 'Solomon'])
        ->and(array_column($question['items'], 'index'))->toBe([0, 1, 2, 3])
        ->and(array_column($question['items'], 'text'))->not->toBe(['Built the ark', 'Defeated Goliath', 'Parted the Red Sea', 'Built the temple'])
        ->toEqualCanonicalizing(['Built the ark', 'Defeated Goliath', 'Parted the Red Sea', 'Built the temple']);

    $picks = array_map(fn (string $match): int => array_search($match, array_column($question['items'], 'text'), true), ['Built the ark', 'Defeated Goliath', 'Parted the Red Sea', 'Built the temple']);
    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'order' => $picks])->assertOk();
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('my_order', $picks);

    $this->travelTo($this->start->copy()->addSeconds(53));
    $this->getJson(route('quiz-clash.state'))
        ->assertJsonPath('reveal.correct_matches', $picks)
        ->assertJsonPath('my_answer.order', $picks)
        ->assertJsonPath('my_answer.points', 145);
});

it('maps, imports, exports and copies the pairs of a match question', function () {
    expect(QuizClashSessionForm::toRecordData(['type' => 'match', 'option_1' => 'A', 'option_2' => 'B', 'option_3' => 'C', 'option_4' => 'D', 'match_1' => 'a', 'match_2' => 'b', 'match_3' => 'c', 'match_4' => 'd']))
        ->toMatchArray(['type' => 'match', 'options' => ['A', 'B', 'C', 'D'], 'matches' => ['a', 'b', 'c', 'd'], 'correct_index' => 0])
        ->not->toHaveKey('match_1');

    $header = 'title,question,option_1,option_2,option_3,option_4,correct,explanation,type';
    $rows = [',Q1,நோவா = பேழையை கட்டினார்,B=b = x,C = c,D = d,,,match', ...array_slice(clashRows(), 1)];
    expect(QuizClashSpreadsheet::import($this->session, clashCsv($rows, $header), 'csv'))->toBe([]);

    $pairs = ['type' => QuizClashQuestionType::MatchPairs, 'options' => ['நோவா', 'B', 'C', 'D'], 'matches' => ['பேழையை கட்டினார்', 'b = x', 'c', 'd']];
    expect($this->session->questions()->where('position', 1)->first()->only(['type', 'options', 'matches']))->toBe($pairs)
        ->and($this->session->questions()->where('position', 2)->first()->matches)->toBeNull();

    $path = tempnam(sys_get_temp_dir(), 'qc').'.xlsx';
    file_put_contents($path, QuizClashSpreadsheet::export($this->session));
    expect(QuizClashSpreadsheet::import($this->session, $path, 'xlsx'))->toBe([])
        ->and($this->session->questions()->where('position', 1)->first()->only(['type', 'options', 'matches']))->toBe($pairs)
        ->and($this->session->duplicate('Copy', now()->addDay())->questions()->where('position', 1)->first()->matches)->toBe($pairs['matches']);
});

it('rejects match rows with a missing or repeated side', function (string $cells, string $message) {
    $header = 'title,question,option_1,option_2,option_3,option_4,correct,explanation,type';

    expect(implode(' ', QuizClashSpreadsheet::parse(clashCsv([",Q1,{$cells},,,match"], $header), 'csv')['errors']))->toContain($message);
})->with([
    'no equals sign' => ['A = a,B,C = c,D = d', 'Row 2: option_2 must be a pair typed as left = right.'],
    'empty right side' => ['A = a,B =,C = c,D = d', 'Row 2: option_2 must be a pair typed as left = right.'],
    'repeated left side' => ['A = a,a = b,C = c,D = d', 'Row 2: every left side of a match must be different.'],
    'repeated right side' => ['A = a,B = A,C = c,D = d', 'Row 2: every right side of a match must be different.'],
]);

it('gives full ties a unique stable rank by time, then join time, then id', function () {
    $a = clashPlayer($this->session, ['score' => 100, 'total_ms' => 5000, 'joined_at' => now()]);
    $b = clashPlayer($this->session, ['score' => 100, 'total_ms' => 4000, 'joined_at' => now()]);
    $c = clashPlayer($this->session, ['score' => 100, 'total_ms' => 4000, 'joined_at' => now()->subMinute()]);
    $d = clashPlayer($this->session, ['score' => 100, 'total_ms' => 4000, 'joined_at' => now()->subMinute()]);

    $ids = array_column($this->engine->computeStandings($this->session), 'id');

    expect($ids)->toBe([$c->id, $d->id, $b->id, $a->id]);
});

it('never leaks the correct answer while a question is open', function () {
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);
    $this->travelTo($this->start->copy()->addSeconds(10));

    $json = $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertOk()->json();

    expect($json['state'])->toBe('question')
        ->and($json['question']['options'])->toHaveCount(4)
        ->and(json_encode($json))->not->toContain('correct');
});

it('sends an absolute phase end time so the client countdown ignores network latency', function () {
    $user = User::factory()->approved()->create();
    $this->travelTo($this->start->copy()->addSeconds(10));

    $json = $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertOk()->json();

    expect($json['ends_at_ms'])->toBe($json['server_ms'] + $json['remaining_ms']);
});

it('returns the saved choice so the selection survives a reload', function () {
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);

    $this->travelTo($this->start->copy()->addSeconds(5));
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('my_choice', null)->assertJsonPath('answered', false);

    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'choice' => 2])->assertOk();
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('my_choice', 2)->assertJsonPath('answered', true);
});

it('reveals results only after the grace period', function () {
    $user = User::factory()->approved()->create();
    $this->engine->join($this->session, $user);

    $this->travelTo($this->start->copy()->addSeconds(51));
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('revealed', false)->assertJsonMissingPath('reveal');

    $this->travelTo($this->start->copy()->addSeconds(53));
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('revealed', true)->assertJsonPath('reveal.correct_index', 1);
});

it('shows only the top 3 plus the playing user after a question', function () {
    foreach ([500, 400, 300, 200] as $score) {
        clashPlayer($this->session, ['score' => $score]);
    }
    $me = clashPlayer($this->session, ['score' => 100]);

    $this->travelTo($this->start->copy()->addSeconds(53));
    $this->actingAs($me->user)->getJson(route('quiz-clash.state'))
        ->assertJsonPath('state', 'results')
        ->assertJsonCount(3, 'top')
        ->assertJsonPath('top.2.rank', 3)
        ->assertJsonPath('me.rank', 5)
        ->assertJsonPath('me.score', 100)
        ->assertJsonPath('me.name', $me->user->leaderboard_name);
});

it('sends no standings with the last question results, even for a hidden game', function (bool $hidden) {
    $this->session->update(['hidden_at' => $hidden ? now() : null]);
    $player = clashPlayer($this->session, ['score' => 300]);
    $last = $this->start->copy()->addSeconds((QuizClashSession::MIN_QUESTIONS - 1) * $this->session->cycleSeconds() + 53);

    $this->travelTo($last);
    $this->actingAs($player->user)->getJson(route('quiz-clash.state'))
        ->assertJsonPath('state', 'results')
        ->assertJsonPath('position', QuizClashSession::MIN_QUESTIONS)
        ->assertJsonPath('final_next', true)
        ->assertJsonPath('reveal.correct_index', 1)
        ->assertJsonMissingPath('top')
        ->assertJsonMissingPath('me');
})->with(['visible' => false, 'hidden' => true]);

it('plays a game with more than the minimum number of questions to the end', function () {
    $this->session->delete();
    $long = QuizClashSession::factory()->withQuestions(QuizClashSession::MAX_QUESTIONS)->startingAt($this->start)->create();
    $player = clashPlayer($long);
    $cycle = $long->cycleSeconds();

    expect($long->endsAt()->equalTo($this->start->copy()->addSeconds(QuizClashSession::MAX_QUESTIONS * $cycle)))->toBeTrue();

    $this->travelTo($this->start->copy()->addSeconds(5 * $cycle + 5));
    $this->actingAs($player->user)->getJson(route('quiz-clash.state'))
        ->assertJsonPath('state', 'question')
        ->assertJsonPath('position', 6)
        ->assertJsonPath('total', QuizClashSession::MAX_QUESTIONS);

    $this->travelTo($this->start->copy()->addSeconds((QuizClashSession::MAX_QUESTIONS - 1) * $cycle + 53));
    $this->getJson(route('quiz-clash.state'))
        ->assertJsonPath('state', 'results')
        ->assertJsonPath('position', QuizClashSession::MAX_QUESTIONS)
        ->assertJsonPath('final_next', true);

    $this->travelTo($long->endsAt()->addSeconds(5));
    Cache::flush();
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('state', 'finished');
});

it('serves join and answer through the endpoints and blocks guests and unapproved users', function () {
    $this->postJson(route('quiz-clash.join'))->assertUnauthorized();

    $pending = User::factory()->create(['approved_at' => null]);
    $this->actingAs($pending)->postJson(route('quiz-clash.join'))->assertForbidden();

    $user = User::factory()->approved()->create();
    $this->actingAs($user)->postJson(route('quiz-clash.join'))->assertOk()->assertJson(['joined' => true]);

    $this->travelTo($this->start->copy()->addSeconds(5));
    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'choice' => 1])->assertOk()->assertJsonMissingPath('correct');
    $this->postJson(route('quiz-clash.answer'), ['position' => 1, 'choice' => 1])->assertStatus(409);
});

it('finishes ended games and prunes old answers in housekeeping', function () {
    $player = clashPlayer($this->session, ['score' => 150]);
    $this->travelTo($this->session->endsAt()->addMinutes(1));

    $this->artisan('quiz-clash:housekeep')->assertSuccessful();

    expect($this->session->fresh()->status)->toBe(QuizClashStatus::Finished)
        ->and($player->fresh()->rank)->toBe(1);
});

it('redirects the generic game page and shows the home card', function () {
    $this->seed(GamesSeeder::class);

    $this->get(route('home'))->assertOk()->assertSee(route('quiz-clash.show'), false);
    $this->get(route('games.show', 'quiz-clash'))->assertRedirect(route('quiz-clash.show'));
});

it('shows the last finished game top 5 on the home page until the next game starts', function () {
    $this->seed(GamesSeeder::class);
    foreach (range(1, 6) as $i) {
        clashPlayer($this->session, ['score' => 700 - $i * 10]);
    }
    $this->travelTo($this->session->endsAt()->addMinutes(1));
    $this->artisan('quiz-clash:housekeep')->assertSuccessful();
    $this->travelTo($this->session->endsAt()->addMinutes(30));

    $next = QuizClashSession::factory()->withQuestions()->startingAt(now()->addHour())->create();

    $this->get(route('home'))->assertOk()->assertSee('Quiz Clash')->assertSee('670')->assertDontSee('640');

    $this->travelTo($next->starts_at->addSeconds(5));

    $this->get(route('home'))->assertOk()->assertDontSee('670');
});

it('is available to regular approved players when a session is scheduled', function () {
    $this->seed(GamesSeeder::class);
    $this->travelTo($this->start->copy()->addSeconds(10));
    $player = User::factory()->approved()->create();

    $this->actingAs($player)->get(route('quiz-clash.show'))->assertOk();
    $this->getJson(route('quiz-clash.state'))->assertOk();
    $this->get(route('home'))->assertSee('Quiz Clash');
});

it('lists a scheduled game in today\'s games and the games grid, and hides it once it has ended', function () {
    $this->seed(GamesSeeder::class);
    $this->travelTo($this->start->copy()->setTimezone(config('vgames.site_timezone'))->startOfDay()->addHour());
    $this->session->update(['starts_at' => now()->addHours(3)]);

    $this->get(route('home'))->assertOk()
        ->assertSee('Today\'s games', false)
        ->assertSee(route('quiz-clash.show'), false)
        ->assertSee('Live starts in')
        ->assertSee('Multiplayer')
        ->assertSee($this->session->starts_at->copy()->setTimezone(config('vgames.site_timezone'))->format('j M, g:i A').' · Join 5 min early')
        ->assertDontSee('Lobby opens')
        ->assertDontSee($this->session->endsAt()->copy()->setTimezone(config('vgames.site_timezone'))->format('g:i A').'</p>', false)
        ->assertDontSee('Live multiplayer');

    $this->travelTo($this->session->fresh()->starts_at->addSeconds(5));
    $this->get(route('home'))->assertOk()->assertSee('Ends in')->assertDontSee('Join 5 min early');

    $this->travelTo($this->session->fresh()->endsAt()->addSeconds(5));
    $this->get(route('home'))->assertOk()->assertDontSee('Ends in')->assertDontSee('Live starts in');
});

it('shows the next game on the home page while the previous one is still lingering', function () {
    $this->seed(GamesSeeder::class);
    $this->travelTo($this->session->endsAt()->addMinutes(2));
    QuizClashSession::factory()->withQuestions()->startingAt(now()->addMinutes(20))->create();

    $this->get(route('home'))->assertOk()->assertSee('Live starts in');
});

it('lets an admin schedule a game and rejects an overlapping one', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListQuizClashSessions::class)->assertCanSeeTableRecords([$this->session]);

    Livewire::test(CreateQuizClashSession::class)
        ->fillForm(['title' => 'Clash', 'starts_at' => $this->start->copy()->addMinutes(2), 'max_players' => 100])
        ->call('create')
        ->assertHasFormErrors(['starts_at']);
});

it('shows the next game once its lobby opens, even while the last game lingers', function () {
    $ended = $this->session->endsAt();
    $next = QuizClashSession::factory()->withQuestions()->startingAt($ended->copy()->addMinutes(9))->create();

    expect($this->engine->currentSession($ended->copy()->addMinutes(2))->id)->toBe($this->session->id)
        ->and($this->engine->currentSession($ended->copy()->addMinutes(4))->id)->toBe($next->id);
});

it('lets an admin set the timing per game within limits', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = QuizClashSession::factory()->withQuestions()->startingAt(now()->addHours(3))->create();

    Livewire::test(EditQuizClashSession::class, ['record' => $game->getRouteKey()])
        ->fillForm(['question_seconds' => 10, 'result_seconds' => 61])
        ->call('save')
        ->assertHasFormErrors(['question_seconds', 'result_seconds']);

    Livewire::test(EditQuizClashSession::class, ['record' => $game->getRouteKey()])
        ->fillForm(['question_seconds' => 30, 'result_seconds' => 15])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($game->fresh())->question_seconds->toBe(30)->result_seconds->toBe(15)
        ->and($game->fresh()->cycleSeconds())->toBe(45);
});

it('saves reordered questions without clashing positions', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = QuizClashSession::factory()->withQuestions()->startingAt(now()->addHours(3))->create();
    $original = $game->questions()->pluck('question')->all();

    $page = Livewire::test(EditQuizClashSession::class, ['record' => $game->getRouteKey()]);
    $page->callAction(
        TestAction::make('reorder')->schemaComponent('questions'),
        arguments: ['items' => array_reverse(array_keys($page->get('data.questions')))],
    )
        ->call('save')
        ->assertHasNoFormErrors();

    expect($game->questions()->pluck('question')->all())->toBe(array_reverse($original))
        ->and($game->questions()->pluck('position')->all())->toBe([1, 2, 3, 4, 5]);
});

it('saves a match question from the admin form and rejects repeated or unsafe sides', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = QuizClashSession::factory()->withQuestions()->startingAt(now()->addHours(3))->create();
    $page = Livewire::test(EditQuizClashSession::class, ['record' => $game->getRouteKey()]);
    $item = 'data.questions.'.array_key_first($page->get('data.questions'));

    $page->set("{$item}.type", 'match');
    foreach ([['மோசே', 'பத்துக் கட்டளைகள்'], ['நோவா', 'பேழை'], ['தாவீது', 'கோலியாத்'], ['யோனா', 'பெரிய மீன்']] as $i => [$left, $right]) {
        $page->set("{$item}.option_".($i + 1), $left)->set("{$item}.match_".($i + 1), $right);
    }

    $page->set("{$item}.match_2", 'பெரிய மீன்')->call('save')->assertHasErrors(["{$item}.match_4"]);
    $page->set("{$item}.match_2", 'பேழை')->set("{$item}.option_1", 'a = b')->call('save')->assertHasErrors(["{$item}.option_1"]);
    $page->set("{$item}.option_1", 'மோசே')->call('save')->assertHasNoErrors()->assertSee('நோவா = பேழை');

    $question = $game->questions()->orderBy('position')->first();
    expect($question->type)->toBe(QuizClashQuestionType::MatchPairs)
        ->and($question->options)->toBe(['மோசே', 'நோவா', 'தாவீது', 'யோனா'])
        ->and($question->matches)->toBe(['பத்துக் கட்டளைகள்', 'பேழை', 'கோலியாத்', 'பெரிய மீன்']);

    Livewire::test(EditQuizClashSession::class, ['record' => $game->getRouteKey()])
        ->assertSet('data.questions.record-'.$question->getKey().'.match_2', 'பேழை');
});

it('highlights the correct option and shows the answer in the question title', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = QuizClashSession::factory()->withQuestions()->startingAt(now()->addHours(3))->create();
    $first = $game->questions()->orderBy('position')->first();
    $answer = $first->options[$first->correct_index];

    $page = Livewire::test(EditQuizClashSession::class, ['record' => $game->getRouteKey()])
        ->assertSee('Option '.($first->correct_index + 1).' ✓ Correct')
        ->assertSee($first->question.' — ✓ '.$answer);

    $itemKey = array_key_first($page->get('data.questions'));
    $otherIndex = ($first->correct_index + 1) % 4;

    $page->set("data.questions.{$itemKey}.correct", $otherIndex)
        ->assertSee('Option '.($otherIndex + 1).' ✓ Correct')
        ->assertSee($first->question.' — ✓ '.$first->options[$otherIndex]);
});

it('shows a save button at the top of the edit page that submits the form', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(EditQuizClashSession::class, ['record' => $this->session->getRouteKey()])
        ->assertActionExists('saveTop')
        ->assertSeeHtml('form="form"');
});

it('shows a create button at the top of the create page that submits the form', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(CreateQuizClashSession::class)
        ->assertActionExists('createTop')
        ->assertSeeHtml('form="form"');
});

it('locks the timing once the lobby has opened', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(EditQuizClashSession::class, ['record' => $this->session->getRouteKey()])
        ->assertFormFieldIsDisabled('question_seconds')
        ->assertFormFieldIsDisabled('result_seconds')
        ->fillForm(['question_seconds' => 20, 'result_seconds' => 10])
        ->call('save');

    expect($this->session->fresh())->question_seconds->toBe(50)->result_seconds->toBe(22);
});

it('checks overlaps using the game timing', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    QuizClashSession::factory()->withQuestions()->startingAt($this->start->copy()->addMinutes(40))->create();
    $game = QuizClashSession::factory()->withQuestions()->startingAt($this->start->copy()->addHours(3))->create();
    $save = fn (int $questionSeconds, int $resultSeconds) => Livewire::test(EditQuizClashSession::class, ['record' => $game->getRouteKey()])
        ->fillForm(['starts_at' => $this->start->copy()->addMinutes(20), 'question_seconds' => $questionSeconds, 'result_seconds' => $resultSeconds])
        ->call('save');

    $save(120, 60)->assertHasFormErrors(['starts_at']);
    $save(30, 15)->assertHasNoFormErrors();
});

it('duplicates a game with its questions and shared music, changing only title and start time', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $this->session->update(['music_path' => 'quiz-clash-music/theme.mp3', 'end_music_path' => 'quiz-clash-music/end.mp3', 'max_players' => 40]);
    $this->session->questions()->where('position', 1)->update(['type' => QuizClashQuestionType::TrueFalse, 'options' => json_encode(['True', 'False']), 'correct_index' => 0]);
    $this->session->questions()->where('position', 2)->update(['type' => QuizClashQuestionType::Order, 'options' => json_encode(['Genesis', 'Exodus', 'Leviticus', 'Numbers']), 'correct_index' => 0]);
    $this->session->unsetRelation('questions');
    $newStart = $this->start->copy()->addHours(2);

    Livewire::test(ListQuizClashSessions::class)
        ->callTableAction('duplicate', $this->session, ['title' => 'Second clash', 'starts_at' => $newStart])
        ->assertHasNoTableActionErrors();

    $copy = QuizClashSession::where('title', 'Second clash')->firstOrFail();
    expect($copy->status)->toBe(QuizClashStatus::Scheduled)
        ->and($copy->music_path)->toBe('quiz-clash-music/theme.mp3')
        ->and($copy->end_music_path)->toBe('quiz-clash-music/end.mp3')
        ->and($copy->max_players)->toBe(40)
        ->and($copy->questions)->toHaveCount(QuizClashSession::MIN_QUESTIONS)
        ->and($copy->questions->pluck('question')->all())->toBe($this->session->questions->pluck('question')->all())
        ->and($copy->questions->pluck('type')->all())->toBe($this->session->questions->pluck('type')->all())
        ->and($copy->questions->firstWhere('position', 2)->options)->toBe(['Genesis', 'Exodus', 'Leviticus', 'Numbers'])
        ->and($copy->players)->toHaveCount(0);
});

it('rejects duplicating a game onto an overlapping start time', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListQuizClashSessions::class)
        ->callTableAction('duplicate', $this->session, ['title' => 'Clash again', 'starts_at' => $this->start->copy()->addMinutes(2)])
        ->assertHasTableActionErrors(['starts_at']);

    expect(QuizClashSession::count())->toBe(1);
});

it('exposes the lobby music url only when the file exists', function () {
    Storage::fake('public');
    $user = User::factory()->approved()->create();

    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('session.music_url', null)->assertJsonPath('lobby_ms', 300000);

    Storage::disk('public')->put('quiz-clash-music/theme.mp3', 'audio');
    $this->session->update(['music_path' => 'quiz-clash-music/theme.mp3']);
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('session.music_url', Storage::disk('public')->url('quiz-clash-music/theme.mp3'));

    $this->session->update(['music_path' => 'quiz-clash-music/missing.mp3']);
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('session.music_url', null);
});

it('labels the lobby and start times in IST while waiting', function () {
    $tz = config('vgames.site_timezone');
    $this->travelTo(Carbon\Carbon::parse('2026-12-10 12:00', $tz));
    $user = User::factory()->approved()->create();

    $this->session->update(['starts_at' => Carbon\Carbon::parse('2026-12-10 20:35', $tz)->utc()]);
    Cache::flush();
    $this->actingAs($user)->getJson(route('quiz-clash.state'))
        ->assertJsonPath('state', 'waiting')
        ->assertJsonPath('session.lobby_opens_label', '8:30 PM')
        ->assertJsonPath('session.starts_label', '8:35 PM');

    $this->session->update(['starts_at' => Carbon\Carbon::parse('2026-12-11 00:02', $tz)->utc()]);
    Cache::flush();
    $this->getJson(route('quiz-clash.state'))
        ->assertJsonPath('session.lobby_opens_label', '11:57 PM')
        ->assertJsonPath('session.starts_label', 'Tomorrow, 12:02 AM');

    $this->session->update(['starts_at' => Carbon\Carbon::parse('2026-12-13 20:35', $tz)->utc()]);
    Cache::flush();
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('session.starts_label', '13 Dec, 8:35 PM');
});

it('exposes the end of game music url only when the file exists', function () {
    Storage::fake('public');
    $user = User::factory()->approved()->create();

    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('session.end_music_url', null);

    Storage::disk('public')->put('quiz-clash-music/end.mp3', 'audio');
    $this->session->update(['end_music_path' => 'quiz-clash-music/end.mp3']);
    $this->actingAs($user)->getJson(route('quiz-clash.state'))->assertJsonPath('session.end_music_url', Storage::disk('public')->url('quiz-clash-music/end.mp3'));
});

function clashCsv(array $rows, string $header = 'title,question,option_1,option_2,option_3,option_4,correct,explanation'): string
{
    $path = tempnam(sys_get_temp_dir(), 'qc').'.csv';
    file_put_contents($path, $header."\n".implode("\n", $rows));

    return $path;
}

function clashRows(int $count = 5): array
{
    return collect(range(1, $count))->map(fn ($n) => ($n === 1 ? 'New title' : '').','."Q{$n},A,B,C,D,2,note")->all();
}

it('accepts up to ten questions and rejects fewer than five or more than ten', function () {
    expect(QuizClashSpreadsheet::import($this->session, clashCsv(clashRows(10)), 'csv'))->toBe([])
        ->and($this->session->questions()->count())->toBe(10)
        ->and(QuizClashSpreadsheet::import($this->session, clashCsv(clashRows(4)), 'csv'))->toContain('The file must contain 5 to 10 questions (found 4).')
        ->and(QuizClashSpreadsheet::import($this->session, clashCsv(clashRows(11)), 'csv'))->toContain('The file must contain 5 to 10 questions (found 11).')
        ->and($this->session->questions()->count())->toBe(10);
});

it('imports questions from csv and replaces the existing ones', function () {
    $errors = QuizClashSpreadsheet::import($this->session, clashCsv(clashRows()), 'csv');

    expect($errors)->toBe([])
        ->and($this->session->fresh()->title)->toBe('New title')
        ->and($this->session->questions()->pluck('question')->all())->toBe(['Q1', 'Q2', 'Q3', 'Q4', 'Q5'])
        ->and($this->session->questions()->first()->correct_index)->toBe(1);
});

it('imports the downloadable xlsx template', function () {
    $path = tempnam(sys_get_temp_dir(), 'qc').'.xlsx';
    file_put_contents($path, QuizClashSpreadsheet::template());

    expect(QuizClashSpreadsheet::import($this->session, $path, 'xlsx'))->toBe([])
        ->and($this->session->fresh()->title)->toBe('Sunday Bible Clash')
        ->and($this->session->questions()->count())->toBe(6);
});

it('exports the questions in a file that imports back unchanged', function () {
    QuizClashSpreadsheet::import($this->session, clashCsv(clashRows()), 'csv');
    $path = tempnam(sys_get_temp_dir(), 'qc').'.xlsx';
    file_put_contents($path, QuizClashSpreadsheet::export($this->session));

    $parsed = QuizClashSpreadsheet::parse($path, 'xlsx');

    expect($parsed['errors'])->toBe([])
        ->and($parsed['title'])->toBe('New title')
        ->and(collect($parsed['questions'])->pluck('question')->all())->toBe(['Q1', 'Q2', 'Q3', 'Q4', 'Q5'])
        ->and($parsed['questions'][0])->toMatchArray(['option_2' => 'B', 'correct' => 1, 'explanation' => 'note']);
});

it('changes nothing when the file has a wrong row count or a bad row', function () {
    $before = $this->session->questions()->pluck('question')->all();

    $short = QuizClashSpreadsheet::import($this->session, clashCsv(clashRows(4)), 'csv');
    $bad = QuizClashSpreadsheet::import($this->session, clashCsv([...clashRows(4), ',Q5,A,,C,D,9,']), 'csv');

    expect($short)->not->toBe([])
        ->and(implode(' ', $bad))->toContain('Row 6: option_2 is empty', 'Row 6: correct must be 1 to 4')
        ->and($this->session->questions()->pluck('question')->all())->toBe($before);
});

it('locks the import once the game has started or has players', function () {
    expect(QuizClashSpreadsheet::isLocked($this->session))->toBeFalse();

    clashPlayer($this->session);
    expect(QuizClashSpreadsheet::isLocked($this->session))->toBeTrue();
});

it('shows the import action on the create and edit pages', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(CreateQuizClashSession::class)->assertActionExists('importQuestions')->assertActionExists('downloadTemplate');
    Livewire::test(EditQuizClashSession::class, ['record' => $this->session->getKey()])->assertActionExists('importQuestions')->assertActionExists('exportQuestions');
});

it('keeps the player\'s screen awake', function () {
    $this->seed(GamesSeeder::class);
    $this->travelTo($this->start->copy()->addSeconds(10));

    $this->actingAs(adminUser(Role::SuperAdmin))->get(route('quiz-clash.show'))
        ->assertOk()
        ->assertSee("navigator.wakeLock.request('screen')", false);
});
