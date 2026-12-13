<?php

use App\Enums\Role;
use App\Filament\Pages\EmailChecker;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    config(['services.reoon.key' => 'test-key']);
});

it('is only available to super admins', function () {
    $this->actingAs(adminUser(Role::Admin))->get('/admin/email-checker')->assertForbidden();

    auth()->logout();

    $this->actingAs(adminUser(Role::SuperAdmin))->get('/admin/email-checker')->assertOk();
});

it('shows the balance and verifies an email with the key and mode', function () {
    Http::fake([
        '*check-account-balance*' => Http::response([
            'api_status' => 'active',
            'remaining_daily_credits' => 150,
            'remaining_instant_credits' => 5000,
            'status' => 'success',
        ]),
        '*verify*' => Http::response(['email' => 'a@b.com', 'status' => 'safe', 'overall_score' => 98, 'is_safe_to_send' => true]),
    ]);

    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(EmailChecker::class)
        ->assertSee('150')
        ->assertSee('5,000')
        ->fillForm(['email' => 'a@b.com', 'mode' => 'power'])
        ->call('check')
        ->assertHasNoFormErrors()
        ->assertSet('result.status', 'safe')
        ->assertSee('98');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/verify')
        && $request['key'] === 'test-key'
        && $request['mode'] === 'power'
        && $request['email'] === 'a@b.com');
});

it('shows an error and keeps the key out of it when Reoon fails', function () {
    Http::fake([
        '*check-account-balance*' => Http::response(['status' => 'success', 'api_status' => 'active']),
        '*verify*' => Http::response(['status' => 'error', 'reason' => 'Invalid API key'], 200),
    ]);

    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(EmailChecker::class)
        ->fillForm(['email' => 'a@b.com', 'mode' => 'quick'])
        ->call('check')
        ->assertSet('result', null)
        ->assertSet('errorMessage', 'Reoon error: Invalid API key')
        ->assertDontSee('test-key');
});

it('asks for the API key when it is not configured', function () {
    config(['services.reoon.key' => null]);
    Http::fake();

    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(EmailChecker::class)->assertSee('REOON_API_KEY');

    Http::assertNothingSent();
});
