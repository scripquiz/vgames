<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Rules\NoEmailTypo;
use App\Rules\NotDisposableEmail;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('requires the email to be confirmed', function () {
    $this->post('/register', registrationData(['email_confirmation' => 'other@example.com']))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(0);
});

it('rejects a typo in a popular domain and suggests the fix', function () {
    $this->post('/register', registrationData(['email' => 'asha@gamil.com', 'email_confirmation' => 'asha@gamil.com']))
        ->assertSessionHasErrors(['email' => 'Did you mean asha@gmail.com? Please check your email address.']);
});

it('does not flag legitimate domains as typos', function (string $email) {
    expect(NoEmailTypo::suggest($email))->toBeNull();
})->with(['a@gmail.com', 'a@company.in', 'a@example.com', 'a@yahoo.co.in']);

it('rejects disposable email domains', function () {
    $this->post('/register', registrationData(['email' => 'asha@mailinator.com', 'email_confirmation' => 'asha@mailinator.com']))
        ->assertSessionHasErrors('email');

    expect(NotDisposableEmail::isDisposable('x@sub.yopmail.com'))->toBeTrue()
        ->and(NotDisposableEmail::isDisposable('x@example.com'))->toBeFalse();
});

it('rejects a domain with no mail DNS when the check is enabled', function () {
    config(['auth.email_dns_check' => true]);

    $this->post('/register', registrationData(['email' => 'asha@no-such-domain.invalid', 'email_confirmation' => 'asha@no-such-domain.invalid']))
        ->assertSessionHasErrors('email');
});

it('blocks a regular admin from approving a player with an unverified email', function () {
    $this->actingAs(adminUser(Role::Admin, [Permission::UsersApprove]));
    $player = User::factory()->unverified()->create();

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('approve')->table($player), data: ['leaderboard_name' => 'Quiz Champ']);

    expect($player->fresh()->status)->not->toBe(UserStatus::Approved);
});

it('lets a super admin approve an unverified player and marks the email verified', function () {
    $this->actingAs(adminUser(Role::SuperAdmin));
    $player = User::factory()->unverified()->create();

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('approve')->table($player), data: ['leaderboard_name' => 'Quiz Champ']);

    expect($player->fresh()->status)->toBe(UserStatus::Approved)
        ->and($player->fresh()->hasVerifiedEmail())->toBeTrue();
});
