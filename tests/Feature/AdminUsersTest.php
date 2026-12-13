<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('lets admins into the panel and keeps players out', function () {
    $this->actingAs(adminUser())->get('/admin')->assertOk();

    auth()->logout();

    $this->actingAs(User::factory()->approved()->create())->get('/admin')->assertForbidden();
});

it('approves a pending player with a leaderboard name', function () {
    $admin = adminUser(Role::Admin, [Permission::UsersApprove]);
    $player = User::factory()->create();

    $this->actingAs($admin);

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('approve')->table($player), data: ['leaderboard_name' => 'Quiz Champ'])
        ->assertHasNoFormErrors();

    $player->refresh();
    expect($player->status)->toBe(UserStatus::Approved)
        ->and($player->approved_by)->toBe($admin->id)
        ->and($player->approved_at)->not->toBeNull()
        ->and($player->leaderboard_name)->toBe('Quiz Champ');
});

it('hides approve from admins without the permission', function () {
    $player = User::factory()->create();

    $this->actingAs(adminUser());

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('approve')->table($player));
});

it('never offers to ban a super admin', function () {
    $super = adminUser(Role::SuperAdmin);

    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('ban')->table($super));
});

it('lets a super admin toggle a player email verification', function () {
    $player = User::factory()->unverified()->create();

    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('toggleEmailVerification')->table($player));

    expect($player->fresh()->hasVerifiedEmail())->toBeTrue();

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('toggleEmailVerification')->table($player));

    expect($player->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('hides the email verification toggle from non-super admins', function () {
    $player = User::factory()->unverified()->create();

    $this->actingAs(adminUser(Role::Admin, [Permission::UsersManage]));

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('toggleEmailVerification')->table($player));
});

it('lets a super admin send a verification email to an unverified player', function () {
    Notification::fake();
    $player = User::factory()->unverified()->create();

    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('sendVerificationEmail')->table($player));

    Notification::assertSentTo($player, VerifyEmail::class);
});

it('hides send verification email for verified players and non-super admins', function () {
    $verified = User::factory()->create();
    $unverified = User::factory()->unverified()->create();

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('sendVerificationEmail')->table($verified));

    $this->actingAs(adminUser(Role::Admin, [Permission::UsersManage]));
    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('sendVerificationEmail')->table($unverified));
});
