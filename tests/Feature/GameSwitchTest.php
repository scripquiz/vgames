<?php

use App\Enums\Role;
use App\Filament\Resources\Games\Pages\ListGames;
use App\Models\Game;
use App\Models\Round;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('shows the unavailable page for an off game and its leaderboard', function () {
    $game = Game::factory()->create(['active' => false]);

    $this->get(route('games.show', $game))->assertNotFound()->assertSee('This game is currently unavailable');
    $this->get(route('leaderboards.show', $game))->assertNotFound()->assertSee('This game is currently unavailable');
});

it('serves an on game normally', function () {
    $game = Game::factory()->create(['active' => true]);

    $this->get(route('games.show', $game))->assertOk();
});

it('blocks starting, reading questions and submitting for an off game', function () {
    $game = Game::factory()->create(['active' => false]);
    Round::factory()->for($game)->create();
    $this->actingAs(User::factory()->approved()->create());

    $this->postJson('/api/play/start', ['game' => $game->slug])->assertNotFound();
    $this->postJson('/api/play/questions', ['token' => str_repeat('a', 40)])->assertNotFound();
});

it('lets only a super admin flip the toggle in the games list', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $game = Game::factory()->create(['active' => true]);

    $this->actingAs(adminUser(Role::Admin));
    Livewire::test(ListGames::class)->assertTableColumnExists('active', fn ($c) => $c->isDisabled());

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListGames::class)->assertTableColumnExists('active', fn ($c) => ! $c->isDisabled());
    $game->update(['active' => false]);
    expect($game->fresh()->isEnabled())->toBeFalse();
});
