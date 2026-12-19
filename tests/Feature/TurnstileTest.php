<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    User::factory()->approved()->create(['email' => 'p@example.com', 'password' => 'Secret-pass-123']);
});

it('skips the check when no secret key is configured', function () {
    config(['vgames.turnstile.secret_key' => null]);
    Http::fake();

    $this->post('/login', ['email' => 'p@example.com', 'password' => 'Secret-pass-123'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticated();
    Http::assertNothingSent();
});

it('requires a token when a secret key is configured', function () {
    config(['vgames.turnstile.secret_key' => 'test-secret']);

    $this->post('/login', ['email' => 'p@example.com', 'password' => 'Secret-pass-123'])
        ->assertSessionHasErrors('cf-turnstile-response');

    $this->assertGuest();
});

it('rejects a token that Cloudflare does not accept', function () {
    config(['vgames.turnstile.secret_key' => 'test-secret']);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->post('/login', ['email' => 'p@example.com', 'password' => 'Secret-pass-123', 'cf-turnstile-response' => 'bad'])
        ->assertSessionHasErrors('cf-turnstile-response');

    $this->assertGuest();
});

it('signs in with a valid token', function () {
    config(['vgames.turnstile.secret_key' => 'test-secret']);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->post('/login', ['email' => 'p@example.com', 'password' => 'Secret-pass-123', 'cf-turnstile-response' => 'good'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticated();
    Http::assertSent(fn ($request) => $request['secret'] === 'test-secret' && $request['response'] === 'good');
});

it('refuses protected form posts in production when no secret key is configured', function () {
    config(['vgames.turnstile.secret_key' => null]);
    app()->detectEnvironment(fn () => 'production');

    $this->withSession(['_token' => 'tok'])
        ->post('/login', ['_token' => 'tok', 'email' => 'p@example.com', 'password' => 'Secret-pass-123'])
        ->assertStatus(503);

    $this->assertGuest();
});
