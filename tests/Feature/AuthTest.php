<?php

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

function registrationData(array $overrides = []): array
{
    return [
        'full_name' => 'Asha Rao',
        'email' => 'Asha@Example.com',
        'email_confirmation' => 'Asha@Example.com',
        'country' => 'in',
        'mobile' => '98765 43210',
        'password' => 'Secret-pass-123',
        'password_confirmation' => 'Secret-pass-123',
        'privacy' => '1',
        ...$overrides,
    ];
}

it('renders the public pages', function (string $uri) {
    $this->get($uri)->assertOk();
})->with(['/', '/login', '/register', '/forgot-password']);

it('registers a pending player with an E.164 mobile and sends verification mail', function () {
    Notification::fake();

    $this->post('/register', registrationData())->assertRedirect();

    $user = User::sole();
    expect($user->email)->toBe('asha@example.com')
        ->and($user->mobile_e164)->toBe('+919876543210')
        ->and($user->country_code)->toBe('IN')
        ->and($user->status)->toBe(UserStatus::Pending)
        ->and($user->privacy_accepted_at)->not->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeFalse();

    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('registers a player without a mobile number', function () {
    Notification::fake();

    $this->post('/register', registrationData(['mobile' => '']))->assertSessionHasNoErrors();

    expect(User::sole()->mobile_e164)->toBeNull();
});

it('rejects invalid registrations', function (array $overrides, string $field) {
    $this->post('/register', registrationData($overrides))->assertSessionHasErrors($field);

    expect(User::count())->toBe(0);
})->with([
    'privacy not accepted' => [['privacy' => null], 'privacy'],
    'invalid mobile' => [['mobile' => '12345'], 'mobile'],
    'unknown country' => [['country' => 'XX'], 'country'],
    'short name' => [['full_name' => 'A'], 'full_name'],
]);

it('rejects a mobile number that is already registered in another format', function () {
    User::factory()->create(['mobile_e164' => '+919876543210']);

    $this->post('/register', registrationData(['mobile' => '+91 98765-43210']))
        ->assertSessionHasErrors(['mobile' => 'This mobile number is already registered.']);
});

it('sends unverified users to the verification notice', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/profile')->assertRedirect(route('verification.notice'));
});

it('shows the profile to verified users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->full_name);
});

it('verifies the email from the signed link without a session', function () {
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('verification.confirm', now()->addHour(), [
        'id' => $user->getKey(),
        'hash' => sha1($user->getEmailForVerification()),
    ]);

    $this->get($url)->assertRedirect(route('login'))->assertSessionHas('status', 'email-verified');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects a verification link with a wrong hash', function () {
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('verification.confirm', now()->addHour(), [
        'id' => $user->getKey(),
        'hash' => sha1('someone-else@example.com'),
    ]);

    $this->get($url)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
