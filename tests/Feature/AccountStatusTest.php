<?php

use App\Enums\UserStatus;
use App\Models\User;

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
