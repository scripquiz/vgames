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

it('ignores the home page and auth pages as a return target', function () {
    $user = User::factory()->approved()->create();

    $this->from('/register')->get('/login');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(url(config('fortify.redirects.login')));
});
