<?php

use App\Enums\Role;
use App\Filament\Resources\Feedback\Pages\ListFeedback;
use App\Models\Feedback;
use App\Models\Message;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** @return array<string, string> */
function contactPayload(array $overrides = []): array
{
    return [
        'name' => 'Asha Guest',
        'email' => 'asha@example.com',
        'subject' => 'Cannot sign in',
        'message' => 'I forgot my password.',
        ...$overrides,
    ];
}

it('asks guests for a name and email but not signed-in users', function () {
    $this->get(route('contact.create'))->assertOk()->assertSee('name="name"', false);

    $this->actingAs(User::factory()->approved()->create())
        ->get(route('contact.create'))
        ->assertOk()
        ->assertDontSee('name="name"', false)
        ->assertSee('name="subject"', false);
});

it('saves a contact message from a guest', function () {
    $this->post(route('contact.store'), contactPayload())
        ->assertRedirect(route('contact.create'))
        ->assertSessionHas('status');

    $this->assertDatabaseHas('feedback', [...contactPayload(), 'category' => Feedback::CONTACT, 'user_id' => null]);
});

it('links a signed-in sender without storing a typed name or email', function () {
    $user = User::factory()->approved()->create();

    $this->actingAs($user)->post(route('contact.store'), contactPayload())->assertSessionHasNoErrors();

    $this->assertDatabaseHas('feedback', ['user_id' => $user->id, 'name' => null, 'email' => null, 'subject' => 'Cannot sign in']);
});

it('rejects an incomplete contact message', function (string $field, string $value) {
    $this->post(route('contact.store'), contactPayload([$field => $value]))->assertSessionHasErrors($field);

    expect(Feedback::count())->toBe(0);
})->with([
    'no name' => ['name', ''],
    'bad email' => ['email', 'nope'],
    'no subject' => ['subject', ''],
    'no message' => ['message', ''],
]);

it('quietly drops messages that fill the hidden field', function () {
    $this->post(route('contact.store'), contactPayload(['leave_blank' => 'spam']))->assertSessionHas('status');

    expect(Feedback::count())->toBe(0);
});

it('limits contact messages to five an hour', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('contact.store'), contactPayload())->assertRedirect();
    }

    $this->post(route('contact.store'), contactPayload())->assertTooManyRequests();
});

it('shows a super admin the full message and filters by category', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $contact = Feedback::factory()->contact()->create(['message' => str_repeat('long text ', 20).'the very end']);
    $bug = Feedback::factory()->create(['category' => 'bug']);

    Livewire::test(ListFeedback::class)
        ->assertCanSeeTableRecords([$contact, $bug])
        ->filterTable('category', Feedback::CONTACT)
        ->assertCanSeeTableRecords([$contact])
        ->assertCanNotSeeTableRecords([$bug])
        ->mountAction(TestAction::make('view')->table($contact))
        ->assertMountedActionModalSee([$contact->subject, 'the very end']);
});

it('replies to an approved user in their inbox', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $sender = User::factory()->approved()->create();
    $contact = Feedback::factory()->contact()->create(['user_id' => $sender->id, 'name' => null, 'email' => null, 'subject' => 'Help']);

    Livewire::test(ListFeedback::class)
        ->assertActionHidden(TestAction::make('replyByEmail')->table($contact))
        ->callAction(TestAction::make('reply')->table($contact), ['title' => 'Re: Help', 'body' => 'All fixed now.'])
        ->assertHasNoFormErrors();

    expect(Message::sole()->audience)->toBe(Message::SELECTED)
        ->and($contact->refresh()->read_at)->not->toBeNull();

    $this->actingAs($sender)->get(route('inbox.show', Message::sole()))->assertOk()->assertSee('All fixed now.');
});

it('replies by email to senders without an inbox', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    $guest = Feedback::factory()->contact()->create(['email' => 'a?bcc=x@example.com', 'subject' => 'Hi & bye']);
    $anonymous = Feedback::factory()->create();

    Livewire::test(ListFeedback::class)
        ->assertActionHidden(TestAction::make('reply')->table($guest))
        ->assertActionHasUrl(TestAction::make('replyByEmail')->table($guest), 'mailto:a%3Fbcc%3Dx@example.com?subject=Re%3A%20Hi%20%26%20bye')
        ->assertActionHidden(TestAction::make('replyByEmail')->table($anonymous));
});
