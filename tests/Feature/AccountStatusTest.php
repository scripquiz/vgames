<?php

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\AccountApprovedNotification;
use Illuminate\Support\Facades\Notification;

it('lets pending and approved players sign in', function (string $state) {
    $user = User::factory()->{$state}()->create(['email' => 'p@example.com', 'password' => 'Secret-pass-123']);

    $this->post('/login', ['email' => 'p@example.com', 'password' => 'Secret-pass-123'])->assertRedirect(url('/'));

    $this->assertAuthenticatedAs($user);
})->with(['pending' => 'unverified', 'approved' => 'approved']);

it('blocks rejected and banned players from signing in', function (string $state) {
    User::factory()->{$state}()->create(['email' => 'p@example.com', 'password' => 'Secret-pass-123']);

    $this->post('/login', ['email' => 'p@example.com', 'password' => 'Secret-pass-123'])
        ->assertSessionHasErrors(['email' => UserStatus::from($state)->loginBlockedMessage()]);

    $this->assertGuest();
})->with(['rejected', 'banned']);

it('signs out a player who is banned mid-session', function () {
    $user = User::factory()->approved()->create();
    $this->actingAs($user)->get('/profile')->assertOk();

    $user->status = UserStatus::Banned;
    $user->save();

    $this->actingAs($user->fresh())->get('/profile')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('records the last login time without touching updated_at', function () {
    $user = User::factory()->approved()->create(['email' => 'p@example.com', 'password' => 'Secret-pass-123']);
    $updatedAt = $user->updated_at;

    $this->travel(5)->minutes();
    $this->post('/login', ['email' => 'p@example.com', 'password' => 'Secret-pass-123']);

    $user->refresh();
    expect($user->last_login_at)->not->toBeNull()
        ->and($user->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('emails a pending player once when they are approved', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $user->status = UserStatus::Approved;
    $user->save();
    $user->update(['leaderboard_name' => 'Asha']);

    Notification::assertSentToTimes($user, AccountApprovedNotification::class, 1);
});

it('does not send the approval email for other status changes', function (string $from, string $to) {
    Notification::fake();
    $user = User::factory()->create(['status' => $from]);

    $user->status = UserStatus::from($to);
    $user->save();

    Notification::assertNothingSent();
})->with([
    'reinstated' => ['banned', 'approved'],
    'rejected' => ['pending', 'rejected'],
]);
