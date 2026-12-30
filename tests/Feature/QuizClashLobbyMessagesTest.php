<?php

use App\Enums\Role;
use App\Filament\Resources\QuizClashLobbyMessages\Pages\ListQuizClashLobbyMessages;
use App\Models\QuizClashLobbyMessage;
use App\Models\QuizClashSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->startOfMinute());
    Cache::flush();
    $this->start = now()->addMinutes(20);
    $this->session = QuizClashSession::factory()->withQuestions()->startingAt($this->start)->create();
    $this->user = User::factory()->approved()->create();
});

function lobbyMessageBodies(QuizClashSession $session): array
{
    return $session->activeLobbyMessages()->pluck('body')->all();
}

it('uses the active default messages in position order when the game has none', function () {
    QuizClashLobbyMessage::factory()->create(['body' => 'Second', 'position' => 2]);
    QuizClashLobbyMessage::factory()->create(['body' => 'First', 'position' => 1]);
    QuizClashLobbyMessage::factory()->inactive()->create(['body' => 'Hidden', 'position' => 0]);

    expect(lobbyMessageBodies($this->session))->toBe(['First', 'Second']);
});

it('replaces the defaults with the game own active messages', function () {
    QuizClashLobbyMessage::factory()->create(['body' => 'Default']);
    QuizClashLobbyMessage::factory()->forSession($this->session)->create(['body' => 'Own', 'position' => 1]);
    QuizClashLobbyMessage::factory()->forSession($this->session)->inactive()->create(['body' => 'Own off', 'position' => 0]);

    expect(lobbyMessageBodies($this->session))->toBe(['Own']);
});

it('falls back to the defaults when all of the game messages are inactive', function () {
    QuizClashLobbyMessage::factory()->create(['body' => 'Default']);
    QuizClashLobbyMessage::factory()->forSession($this->session)->inactive()->create();

    expect(lobbyMessageBodies($this->session))->toBe(['Default']);
});

it('sends the messages only from 10 minutes before the start until the last 30 seconds', function () {
    QuizClashLobbyMessage::factory()->create(['body' => 'Hello', 'reference' => 'John 3:16']);

    $this->travelTo($this->start->copy()->subMinutes(11));
    Cache::flush();
    $this->actingAs($this->user)->getJson(route('quiz-clash.state'))->assertJsonPath('lobby_messages', []);

    $this->travelTo($this->start->copy()->subMinutes(9));
    Cache::flush();
    $this->getJson(route('quiz-clash.state'))
        ->assertJsonPath('lobby_messages.0.body', 'Hello')
        ->assertJsonPath('lobby_messages.0.reference', 'John 3:16')
        ->assertJsonPath('messages_elapsed_ms', 60000)
        ->assertJsonPath('message_ms', QuizClashSession::MESSAGE_SECONDS * 1000);

    $this->travelTo($this->start->copy()->subSeconds(20));
    Cache::flush();
    $this->getJson(route('quiz-clash.state'))->assertJsonPath('lobby_messages', []);
});

it('copies the game messages when the game is duplicated', function () {
    QuizClashLobbyMessage::factory()->forSession($this->session)->inactive()->create(['body' => 'Copy me', 'position' => 3]);

    $copy = $this->session->duplicate('Again', $this->start->copy()->addHours(2));

    expect($copy->lobbyMessages)->toHaveCount(1)
        ->and($copy->lobbyMessages->first()->only(['body', 'position', 'is_active']))->toBe(['body' => 'Copy me', 'position' => 3, 'is_active' => false])
        ->and($this->session->lobbyMessages()->count())->toBe(1);
});

it('lists only the default messages on the admin page', function () {
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $default = QuizClashLobbyMessage::factory()->create();
    $own = QuizClashLobbyMessage::factory()->forSession($this->session)->create();

    Livewire\Livewire::test(ListQuizClashLobbyMessages::class)
        ->assertCanSeeTableRecords([$default])
        ->assertCanNotSeeTableRecords([$own]);
});
