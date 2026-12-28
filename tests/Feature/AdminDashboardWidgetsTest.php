<?php

use App\Enums\Role;
use App\Filament\Widgets\ActivityTimeline;
use App\Filament\Widgets\DashboardStats;
use App\Filament\Widgets\OnlineUsers;
use App\Filament\Widgets\PlaysChart;
use App\Filament\Widgets\RecentFeedback;
use App\Filament\Widgets\TopGames;
use App\Models\Feedback;
use App\Models\Score;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
    expect(RecentFeedback::canView())->toBeTrue()
        ->and(OnlineUsers::canView())->toBeTrue();

    $this->actingAs(adminUser());

    Livewire::test(DashboardStats::class)->assertSee('Players')->assertDontSee('Unread messages');
    expect(RecentFeedback::canView())->toBeFalse()
        ->and(OnlineUsers::canView())->toBeFalse();
});

it('lists users active in the last few minutes and counts guests', function () {
    $recent = User::factory()->create(['full_name' => 'Real Fullname', 'leaderboard_name' => 'RecentReader']);
    $unnamed = User::factory()->create(['full_name' => 'Fallback Fullname', 'leaderboard_name' => null]);
    $stale = User::factory()->create(['leaderboard_name' => 'StaleSleeper']);

    $session = fn (?int $userId, int $minutesAgo): array => [
        'id' => Str::random(40),
        'user_id' => $userId,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
    ];

    DB::table('sessions')->insert([
        $session($recent->id, 1),
        $session($recent->id, 3),
        $session($unnamed->id, 2),
        $session($stale->id, 30),
        $session(null, 2),
        $session(null, 40),
    ]);

    Livewire::test(OnlineUsers::class)
        ->assertSee('Online now: 2')
        ->assertSee('Guests: 1')
        ->assertSee('RecentReader')
        ->assertDontSee('Real Fullname')
        ->assertSee('Fallback Fullname')
        ->assertDontSee('StaleSleeper');
});

it('renders the activity timeline widget', function () {
    Livewire::test(ActivityTimeline::class)->assertOk()->assertSee('Activity');
});
