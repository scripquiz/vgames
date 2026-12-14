<?php

use App\Enums\Role;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Filament\Resources\Announcements\Pages\CreateAnnouncement;
use App\Models\Announcement;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('shows a live announcement to guests', function () {
    Announcement::factory()->create(['message' => 'Quiz night on Friday']);

    $this->get('/')->assertOk()->assertSee('Quiz night on Friday')->assertSee('data-announcement-close', false);
});

it('hides the close button when it cannot be dismissed', function () {
    Announcement::factory()->fixed()->create(['message' => 'Scheduled downtime']);

    $this->get('/')->assertOk()->assertSee('Scheduled downtime')->assertDontSee('data-announcement-close', false);
});

it('hides switched-off, scheduled and expired announcements', function () {
    Announcement::factory()->off()->create(['message' => 'Off one']);
    Announcement::factory()->scheduled()->create(['message' => 'Future one']);
    Announcement::factory()->expired()->create(['message' => 'Past one']);

    $this->get('/')->assertOk()->assertDontSee('Off one')->assertDontSee('Future one')->assertDontSee('Past one');
});

it('shows approved-only announcements to approved users but not guests or pending users', function () {
    Announcement::factory()->approvedUsersOnly()->create(['message' => 'Members only']);

    $this->get('/')->assertDontSee('Members only');
    $this->actingAs(User::factory()->create())->get('/')->assertDontSee('Members only');
    $this->actingAs(User::factory()->approved()->create())->get('/')->assertSee('Members only');
});

it('hides everything when the global switch is off', function () {
    Announcement::factory()->create(['message' => 'Hello all']);
    Setting::set('announcements_enabled', false);

    $this->get('/')->assertDontSee('Hello all');
});

it('shows a non-dismissible announcement before a dismissible one', function () {
    Announcement::factory()->create(['message' => 'Closable']);
    Announcement::factory()->fixed()->create(['message' => 'Sticky']);

    expect(Announcement::forViewer(null)->first()->message)->toBe('Sticky');
});

it('picks up edits straight away despite the cache', function () {
    $announcement = Announcement::factory()->create(['message' => 'First']);
    $this->get('/')->assertSee('First');

    $announcement->update(['message' => 'Second']);

    $this->get('/')->assertSee('Second')->assertDontSee('First');
});

it('lets admins create announcements and keeps others out', function () {
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $this->actingAs(User::factory()->approved()->create());
    expect(AnnouncementResource::canViewAny())->toBeFalse();

    $this->actingAs(adminUser());
    expect(AnnouncementResource::canViewAny())->toBeTrue();

    Livewire::test(CreateAnnouncement::class)
        ->fillForm(['message' => 'New banner', 'audience' => Announcement::EVERYONE, 'style' => 'info'])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('announcements', ['message' => 'New banner']);
});

it('saves the announcements switch from site settings', function () {
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $this->actingAs(adminUser(Role::SuperAdmin));

    Livewire::test(Settings::class)
        ->fillForm(['announcements_enabled' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Announcement::featureEnabled())->toBeFalse();
});

it('caches plain rows rather than model objects so it survives a serializing cache store', function () {
    Announcement::factory()->create(['message' => 'Cached one']);

    Announcement::forViewer(null);
    $cached = Cache::get('announcements:live:v4');

    expect($cached)->toBeArray()->and($cached[0])->toBeArray()
        ->and(Announcement::forViewer(null)->first())->toBeInstanceOf(Announcement::class)
        ->and(Announcement::forViewer(null)->first()->starts_at)->toBeNull();
});

it('shows a strip by default and a hero when chosen', function () {
    Announcement::factory()->create(['message' => 'Plain strip']);
    $this->get('/')->assertSee('Plain strip')->assertDontSee('data-announcement-hero', false);

    Announcement::all()->each->delete();
    Announcement::factory()->hero()->create(['title' => 'Happy New Year', 'message' => 'Big hero']);
    $this->get('/')->assertSee('Big hero')->assertSee('data-announcement-hero', false)->assertSee('data-announcement-close', false);
});

it('renders the hero image with a phone version', function () {
    Announcement::factory()->hero()->create(['message' => 'Img', 'image' => 'announcements/a.webp', 'mobile_image' => 'announcements/b.webp']);

    $this->get('/')->assertSee('announcements/a.webp', false)->assertSee('announcements/b.webp', false);
});

it('centers the announcement text only when asked', function () {
    Announcement::factory()->create(['message' => 'Left strip']);
    $this->get('/')->assertSee('Left strip')->assertDontSee('flex-1 text-center', false);

    Announcement::all()->each->delete();
    Announcement::factory()->create(['message' => 'Centered strip', 'center_text' => true]);
    $this->get('/')->assertSee('flex-1 text-center', false);
});
