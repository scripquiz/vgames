<?php

use App\Enums\Role;
use App\Filament\Resources\Games\Pages\EditGame;
use App\Models\Game;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\ScheduleEntry;
use App\Models\Score;
use App\Services\GameDeleter;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => Filament::setCurrentPanel(Filament::getPanel('admin')));

function deleterGame(): Game
{
    $game = Game::factory()->create();
    ScheduleEntry::factory()->create(['game_id' => $game->id]);
    Round::factory()->for($game)->ended()->create();
    Round::factory()->for($game)->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2), 'play_date' => now()->addDay()->toDateString()]);

    return $game;
}

it('keeps history: retires the game and drops only upcoming rounds', function () {
    $game = deleterGame();
    Score::factory()->for($game->rounds()->where('ends_at', '<=', now())->first())->create();

    app(GameDeleter::class)->delete($game, GameDeleter::KEEP_HISTORY);

    expect($game->fresh()->retired)->toBeTrue()
        ->and(Round::query()->where('game_id', $game->id)->count())->toBe(1)
        ->and(Score::query()->count())->toBe(1)
        ->and(ScheduleEntry::query()->where('active', true)->count())->toBe(0);
});

it('deletes upcoming only and leaves the game active', function () {
    $game = deleterGame();

    app(GameDeleter::class)->delete($game, GameDeleter::UPCOMING_ONLY);

    expect($game->fresh()->retired)->toBeFalse()
        ->and(Round::query()->where('game_id', $game->id)->count())->toBe(1);
});

it('keeps an upcoming round that already has plays', function () {
    $game = deleterGame();
    $upcoming = $game->rounds()->where('starts_at', '>', now())->first();
    PlaySession::query()->create(['round_id' => $upcoming->id, 'token_hash' => hash('sha256', 'x'), 'started_at' => now(),
        'ip_hash' => hash('sha256', 'ip'), 'user_agent_hash' => hash('sha256', 'ua')]);

    app(GameDeleter::class)->delete($game, GameDeleter::UPCOMING_ONLY);

    expect(Round::query()->where('game_id', $game->id)->count())->toBe(2);
});

it('deletes everything and logs it', function () {
    $game = deleterGame();
    Score::factory()->for($game->rounds()->where('ends_at', '<=', now())->first())->create();

    app(GameDeleter::class)->delete($game, GameDeleter::EVERYTHING);

    expect(Game::query()->find($game->id))->toBeNull()
        ->and(Round::query()->count())->toBe(0)
        ->and(Score::query()->count())->toBe(0)
        ->and(ScheduleEntry::query()->count())->toBe(0);
    expect(Activity::query()->where('log_name', 'games')->count())->toBeGreaterThan(0);
});

it('requires the typed name to delete everything from the admin page', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $game = deleterGame();

    Livewire::test(EditGame::class, ['record' => $game->getRouteKey()])
        ->callAction('removeGame', data: ['option' => GameDeleter::EVERYTHING, 'confirm_name' => 'wrong'])
        ->assertHasActionErrors();
    expect(Game::query()->find($game->id))->not->toBeNull();

    Livewire::test(EditGame::class, ['record' => $game->getRouteKey()])
        ->callAction('removeGame', data: ['option' => GameDeleter::EVERYTHING, 'confirm_name' => $game->name])
        ->assertHasNoActionErrors();
    expect(Game::query()->find($game->id))->toBeNull();
});
