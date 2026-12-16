<?php

use App\Enums\NoteReason;
use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Listeners\SkipInternalMailDomains;
use App\Models\User;
use App\Support\EmailAudience;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('saves a note and reason when approving', function () {
    $admin = adminUser(Role::Admin, [Permission::UsersApprove]);
    $player = User::factory()->create();

    $this->actingAs($admin);

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('approve')->table($player), data: [
            'leaderboard_name' => 'Quiz Champ',
            'note_reason' => NoteReason::EmailNotVerified->value,
            'admin_note' => '  Will verify later  ',
        ])
        ->assertHasNoFormErrors();

    $player->refresh();
    expect($player->note_reason)->toBe('email_not_verified')
        ->and($player->admin_note)->toBe('Will verify later');
});

it('lets a super admin set a password and forces a change', function () {
    $admin = adminUser(Role::SuperAdmin);
    $player = User::factory()->approved()->create(['password' => 'old-password-1']);

    $this->actingAs($admin);

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('setPassword')->table($player), data: [
            'generate' => false,
            'password' => 'brand-new-pass',
            'reason' => 'Forgot it',
        ])
        ->assertHasNoFormErrors();

    $player->refresh();
    expect(Hash::check('brand-new-pass', $player->password))->toBeTrue()
        ->and(Hash::check('old-password-1', $player->password))->toBeFalse()
        ->and($player->must_change_password)->toBeTrue()
        ->and($player->admin_note)->toContain('Forgot it');
});

it('hides set password from non super admins', function () {
    $player = User::factory()->approved()->create();

    $this->actingAs(adminUser(Role::Admin, [Permission::UsersManage]));

    Livewire::test(ListUsers::class)
        ->assertActionHidden(TestAction::make('setPassword')->table($player));
});

it('redirects a player who must change password to the profile until they do', function () {
    $player = User::factory()->approved()->create(['must_change_password' => true]);

    $this->actingAs($player)->get(route('inbox.index'))->assertRedirect(route('profile'));
    $this->actingAs($player)->get(route('profile'))->assertOk();

    $player->forceFill(['must_change_password' => false])->save();

    $this->actingAs($player)->get(route('inbox.index'))->assertOk();
});

it('skips mail to internal domains but still sends to others', function () {
    Mail::fake();
    config(['mail.default' => 'array']);

    $send = function (string $to): bool {
        $message = (new Email)->from('from@example.com')->to($to)->text('hi');

        return (new SkipInternalMailDomains)->handle(
            new MessageSending($message)
        ) !== false;
    };

    expect($send('nobody@vvlm.in'))->toBeFalse()
        ->and($send('real@example.com'))->toBeTrue();
});

it('excludes internal domains from the email audience', function () {
    $internal = User::factory()->approved()->create(['email' => 'a@vvlm.in']);
    $normal = User::factory()->approved()->create(['email' => 'b@example.com']);

    $emails = EmailAudience::deliverable(EmailAudience::ALL)->pluck('email')->all();

    expect($emails)->toContain($normal->email)->not->toContain($internal->email);
});
