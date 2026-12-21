<?php

use App\Enums\Role;
use App\Filament\Resources\Feedback\FeedbackResource;
use App\Filament\Resources\Feedback\Pages\ListFeedback;
use App\Models\Feedback;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

it('shows the beta ribbon only when the flag is on', function () {
    config(['app.beta' => true]);
    $this->get('/')->assertOk()->assertSee('data-beta-ribbon', false);

    config(['app.beta' => false]);
    $this->get('/')->assertOk()->assertDontSee('data-beta-ribbon', false);
});

it('saves feedback from a guest with an optional email', function () {
    $this->postJson(route('feedback.store'), [
        'message' => 'The timer is hard to see.',
        'category' => 'idea',
        'email' => 'guest@example.com',
        'page_url' => 'http://vgames.test/',
    ])->assertCreated();

    $this->assertDatabaseHas('feedback', [
        'user_id' => null,
        'email' => 'guest@example.com',
        'category' => 'idea',
        'message' => 'The timer is hard to see.',
    ]);
});

it('attaches the signed-in user and defaults the category', function () {
    $user = User::factory()->approved()->create();

    $this->actingAs($user)
        ->postJson(route('feedback.store'), ['message' => 'Works great.'])
        ->assertCreated();

    $this->assertDatabaseHas('feedback', ['user_id' => $user->id, 'category' => 'other', 'email' => null]);
});

it('rejects invalid feedback', function (array $payload, string $field) {
    $this->postJson(route('feedback.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Feedback::count())->toBe(0);
})->with([
    'missing message' => [[], 'message'],
    'unknown category' => [['message' => 'Hello there', 'category' => 'spam'], 'category'],
    'bad email' => [['message' => 'Hello there', 'email' => 'nope'], 'email'],
]);

it('throttles feedback after five a hour', function () {
    RateLimiter::clear('feedback');

    foreach (range(1, 5) as $i) {
        $this->postJson(route('feedback.store'), ['message' => "Note {$i}"])->assertCreated();
    }

    $this->postJson(route('feedback.store'), ['message' => 'One too many'])->assertTooManyRequests();
});

it('lets only super admins read and mark feedback', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $feedback = Feedback::factory()->create();

    $this->actingAs(User::factory()->approved()->create());
    expect(Filament::getPanel('admin')->getResources())->toContain(FeedbackResource::class)
        ->and(auth()->user()->can('viewAny', Feedback::class))->toBeFalse();

    $this->actingAs(adminUser());
    expect(auth()->user()->can('viewAny', Feedback::class))->toBeFalse();
    Livewire::test(ListFeedback::class)->assertForbidden();

    $this->actingAs(adminUser(Role::SuperAdmin));
    Livewire::test(ListFeedback::class)
        ->assertCanSeeTableRecords([$feedback])
        ->callAction(TestAction::make('markRead')->table($feedback));

    expect($feedback->refresh()->read_at)->not->toBeNull();
});
