<?php

use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\Messages\Pages\CreateMessage;
use App\Filament\Resources\Messages\Pages\ListMessages;
use App\Models\Message;
use App\Models\MessageRecipient;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

it('sends to every approved user only when audience is all', function () {
    $approved = User::factory()->approved()->count(2)->create();
    User::factory()->create();

    $message = Message::factory()->create();

    expect($message->sendTo())->toBe(2)
        ->and($message->recipients()->pluck('user_id')->all())->toEqualCanonicalizing($approved->pluck('id')->all());
});

it('sends only to the selected approved users and never twice', function () {
    [$a, $b] = User::factory()->approved()->count(2)->create();
    $pending = User::factory()->create();
    $message = Message::factory()->create(['audience' => Message::SELECTED]);

    expect($message->sendTo([$a->id, $pending->id]))->toBe(1);
    $message->sendTo([$a->id]);

    expect($message->recipients()->count())->toBe(1)
        ->and($message->recipients()->first()->user_id)->toBe($a->id);
});

it('marks a message opened once when the recipient views it', function () {
    $user = User::factory()->approved()->create();
    $receipt = MessageRecipient::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->get(route('inbox.show', $receipt))->assertOk()->assertSee($receipt->message->title);
    $first = $receipt->fresh()->read_at;

    expect($first)->not->toBeNull();

    $this->travel(1)->hours();
    $this->actingAs($user)->get(route('inbox.show', $receipt));

    expect($receipt->fresh()->read_at->equalTo($first))->toBeTrue();
});

it('records an acknowledgement', function () {
    $user = User::factory()->approved()->create();
    $receipt = MessageRecipient::factory()->create([
        'user_id' => $user->id,
        'message_id' => Message::factory()->requiringAcknowledgement(),
    ]);

    $this->actingAs($user)->post(route('inbox.acknowledge', $receipt))->assertRedirect(route('inbox.show', $receipt));

    expect($receipt->fresh()->acknowledged_at)->not->toBeNull()->and($receipt->fresh()->read_at)->not->toBeNull();
});

it('hides other users messages and the inbox from guests and pending users', function () {
    $receipt = MessageRecipient::factory()->create();

    $this->get(route('inbox.index'))->assertRedirect();
    $this->actingAs(User::factory()->approved()->create())->get(route('inbox.show', $receipt))->assertNotFound();
    $this->actingAs($receipt->user)->post(route('inbox.acknowledge', $receipt))->assertRedirect();
});

it('lists only the user\'s own messages in the inbox', function () {
    $user = User::factory()->approved()->create();
    MessageRecipient::factory()->create(['user_id' => $user->id, 'message_id' => Message::factory()->create(['title' => 'Mine'])]);
    MessageRecipient::factory()->create(['message_id' => Message::factory()->create(['title' => 'Theirs'])]);

    $this->actingAs($user)->get(route('inbox.index'))->assertOk()->assertSee('Mine')->assertDontSee('Theirs');
});

it('lets admins send to all or selected users and keeps others out', function () {
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $users = User::factory()->approved()->count(3)->create();

    $this->actingAs(User::factory()->approved()->create());
    expect(MessageResource::canViewAny())->toBeFalse();

    $this->actingAs(adminUser());
    expect(MessageResource::canViewAny())->toBeTrue();

    Livewire::test(CreateMessage::class)
        ->fillForm(['title' => 'Selected', 'body' => 'Hi', 'audience' => Message::SELECTED, 'recipient_ids' => [$users[0]->id]])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Message::where('title', 'Selected')->first()->recipients()->count())->toBe(1);

    Livewire::test(CreateMessage::class)
        ->fillForm(['title' => 'Everyone', 'body' => 'Hi', 'audience' => Message::ALL])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Message::where('title', 'Everyone')->first()->recipients()->count())->toBeGreaterThanOrEqual(3);
});

it('logs sending and deleting a message', function () {
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    User::factory()->approved()->count(2)->create();
    $admin = adminUser();
    $this->actingAs($admin);

    Livewire::test(CreateMessage::class)
        ->fillForm(['title' => 'Logged', 'body' => 'Hi', 'audience' => Message::ALL])
        ->call('create');

    $message = Message::where('title', 'Logged')->first();
    $entry = Activity::where('log_name', 'messages')->first();

    expect($entry->causer_id)->toBe($admin->id)
        ->and($entry->subject_id)->toBe($message->id)
        ->and($entry->properties['recipients'])->toBeGreaterThanOrEqual(2);

    Livewire::test(ListMessages::class)->callTableAction('delete', $message);

    expect(Activity::where('log_name', 'messages')->count())->toBe(2);
});
