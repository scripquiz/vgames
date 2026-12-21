<?php

use App\Enums\Role;
use App\Filament\Widgets\ActivityTimeline;
use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\PlaysChart;
use App\Filament\Widgets\RecentFeedback;
use App\Filament\Widgets\TopGames;
use App\Models\Feedback;
use App\Models\Score;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
});

it('renders the dashboard stats widget', function () {
    Livewire::test(DashboardStats::class)->assertOk()->assertSee('Players');
});

it('renders the plays chart widget', function () {
    Livewire::test(PlaysChart::class)->assertOk()->assertSee('Plays per day');
});

it('renders the received messages and top games widgets', function () {
    Feedback::factory()->create(['message' => 'Love the word game']);

    Livewire::test(RecentFeedback::class)->assertSee('Love the word game');
    Score::factory()->create();

    Livewire::test(TopGames::class)->assertOk()->assertSee('plays')->assertSee('100%');
});

it('hides received messages from ordinary admins', function () {
    Livewire::test(DashboardStats::class)->assertSee('Unread messages');
    expect(RecentFeedback::canView())->toBeTrue();

    $this->actingAs(adminUser());

    Livewire::test(DashboardStats::class)->assertSee('Players')->assertDontSee('Unread messages');
    expect(RecentFeedback::canView())->toBeFalse();
});

it('renders the activity timeline widget', function () {
    Livewire::test(ActivityTimeline::class)->assertOk()->assertSee('Activity');
});
