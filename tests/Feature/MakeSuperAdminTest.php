<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;

it('promotes an existing user to super admin', function () {
    $user = User::factory()->approved()->create();

    $this->artisan('vgames:make-super-admin', ['email' => $user->email])->assertSuccessful();

    $user->refresh();
    expect($user->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and($user->status)->toBe(UserStatus::Approved);
});

it('restores and promotes a deleted user', function () {
    $user = User::factory()->approved()->create();
    $user->delete();

    $this->artisan('vgames:make-super-admin', ['email' => $user->email])->assertSuccessful();

    $user = User::query()->findOrFail($user->id);
    expect($user->hasRole(Role::SuperAdmin->value))->toBeTrue();
});

it('refuses to create a new account with an invalid mobile number', function () {
    $this->artisan('vgames:make-super-admin', ['email' => 'new@example.com'])
        ->expectsQuestion('Full name', 'New Admin')
        ->expectsQuestion('Mobile number (international, e.g. +919876543210)', '12345')
        ->expectsQuestion('Country code (ISO, e.g. IN)', 'IN')
        ->expectsQuestion('Password', 'Secret-pass-123')
        ->assertFailed();

    expect(User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});
