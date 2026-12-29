<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns the player to the page they clicked log in from', function () {
    $user = User::factory()->approved()->create();

    $this->from('/games/some-game')->get('/login');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(url('/games/some-game'));
});

it('shows a password eye toggle and saved-password help on the login page', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('data-password-toggle="password"', false)
        ->assertSee('Saved password not working?');
});

it('tells the player to retype a wrong password', function () {
    $user = User::factory()->approved()->create();

    $this->from('/login')
        ->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => 'Email or password is wrong. If your browser filled in the password, clear it and type it again.']);

    $this->assertGuest();
});

it('ignores the home page and auth pages as a return target', function () {
    $user = User::factory()->approved()->create();

    $this->from('/register')->get('/login');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(url(config('fortify.redirects.login')));
});
