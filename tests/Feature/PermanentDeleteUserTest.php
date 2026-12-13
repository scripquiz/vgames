<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Feedback;
use App\Models\Score;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('erases the player, scores and feedback and anonymises the activity log', function () {
    $super = adminUser(Role::SuperAdmin);
    $player = User::factory()->approved()->create(['full_name' => 'Secret Person']);
    $other = User::factory()->approved()->create();
    $score = Score::factory()->create(['user_id' => $player->id]);
    $otherScore = Score::factory()->create(['user_id' => $other->id]);
    Feedback::factory()->create(['user_id' => $player->id]);
    $otherFeedback = Feedback::factory()->create(['user_id' => $other->id]);
    $player->update(['full_name' => 'Renamed Secret']);

    $this->actingAs($super);

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('permanentDelete')->table($player), data: ['confirm' => 'DELETE'])
        ->assertHasNoFormErrors();

    expect(User::withTrashed()->find($player->id))->toBeNull()
        ->and(Score::find($score->id))->toBeNull()
        ->and(Score::find($otherScore->id))->not->toBeNull()
        ->and(Feedback::where('user_id', $player->id)->count())->toBe(0)
        ->and(Feedback::find($otherFeedback->id))->not->toBeNull();

    $logs = Activity::query()->where('subject_id', $player->id)->get();
    expect($logs)->not->toBeEmpty()
        ->and(json_encode($logs->pluck('properties')))->not->toContain('Secret')
        ->and(Activity::query()->where('description', 'Player permanently deleted')->where('causer_id', $super->id)->exists())->toBeTrue();
});

it('refuses without the typed word', function () {
    $player = User::factory()->approved()->create();

    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('permanentDelete')->table($player), data: ['confirm' => 'delete'])
        ->assertHasFormErrors(['confirm']);

    expect(User::find($player->id))->not->toBeNull();
});

it('is limited to super admins', function () {
    $player = User::factory()->approved()->create();
    $manager = adminUser(Role::Admin, [Permission::UsersManage]);

    $this->actingAs($manager);

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('permanentDelete')->table($player));
    expect($manager->can('forceDelete', $player))->toBeFalse();
});
