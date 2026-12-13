<?php

use App\Enums\Role;
use App\Filament\Pages\EmailUsers;
use App\Jobs\SendAdminEmailToRecipient;
use App\Mail\AdminBroadcastMail;
use App\Models\SentEmail;
use App\Models\SentEmailRecipient;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function emailForm(array $overrides = []): array
{
    return array_merge(['subject' => 'Hello {name}', 'body' => 'Welcome aboard', 'audience' => 'all'], $overrides);
}

it('is only available to super admins', function () {
    $this->actingAs(adminUser(Role::Admin))->get('/admin/email-users')->assertForbidden();

    auth()->logout();

    $this->actingAs(adminUser(Role::SuperAdmin))->get('/admin/email-users')->assertOk();
});

it('queues one job per verified approved user and skips unverified ones', function () {
    Bus::fake();
    $admin = adminUser(Role::SuperAdmin);
    $verified = User::factory()->approved()->create();
    User::factory()->approved()->unverified()->create();
    User::factory()->banned()->create();

    Livewire::actingAs($admin)->test(EmailUsers::class)
        ->fillForm(emailForm())
        ->call('send');

    $email = SentEmail::first();
    expect($email->recipient_count)->toBe(SentEmailRecipient::count())
        ->and(SentEmailRecipient::where('user_id', $verified->id)->exists())->toBeTrue()
        ->and($email->created_by)->toBe($admin->id);
    Bus::assertDispatchedTimes(SendAdminEmailToRecipient::class, $email->recipient_count);
});

it('sends to a single chosen user by default audience', function () {
    Bus::fake();
    $target = User::factory()->approved()->create();
    User::factory()->approved()->create();

    Livewire::actingAs(adminUser(Role::SuperAdmin))->test(EmailUsers::class)
        ->fillForm(emailForm(['audience' => 'individual', 'user_id' => $target->id]))
        ->call('send');

    expect(SentEmailRecipient::pluck('user_id')->all())->toBe([$target->id]);
});

it('requires a user for the individual audience', function () {
    Livewire::actingAs(adminUser(Role::SuperAdmin))->test(EmailUsers::class)
        ->fillForm(emailForm(['audience' => 'individual']))
        ->call('send')
        ->assertHasFormErrors(['user_id']);

    expect(SentEmail::count())->toBe(0);
});

it('substitutes the first name and records success when the job runs', function () {
    Mail::fake();
    $user = User::factory()->approved()->create(['full_name' => 'Asha Menon']);
    $email = SentEmail::factory()->create(['subject' => 'Hi {name}', 'body' => 'Body', 'button_label' => 'Open', 'button_url' => 'https://example.com']);
    $recipient = SentEmailRecipient::factory()->create(['sent_email_id' => $email->id, 'user_id' => $user->id]);

    SendAdminEmailToRecipient::dispatchSync($recipient);

    Mail::assertSent(AdminBroadcastMail::class, fn ($mail) => $mail->hasTo($user->email) && $mail->envelope()->subject === 'Hi Asha');
    expect($recipient->fresh()->sent_at)->not->toBeNull();
});

it('records a failure when sending throws', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));
    $recipient = SentEmailRecipient::factory()->create();

    SendAdminEmailToRecipient::dispatchSync($recipient);

    $recipient->refresh();
    expect($recipient->failed_at)->not->toBeNull()->and($recipient->error)->toBe('SMTP down');
});

it('sends a test email to the current admin', function () {
    Mail::fake();
    $admin = adminUser(Role::SuperAdmin);

    Livewire::actingAs($admin)->test(EmailUsers::class)
        ->fillForm(emailForm())
        ->call('sendTest');

    Mail::assertSent(AdminBroadcastMail::class, fn ($mail) => $mail->hasTo($admin->email));
});
