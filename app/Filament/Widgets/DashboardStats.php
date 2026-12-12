<?php

namespace App\Filament\Widgets;

use App\Models\Feedback;
use App\Models\Score;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Headline numbers at the top of the admin dashboard. */
class DashboardStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $playsToday = Score::whereDate('created_at', today())->count();
        $playsYesterday = Score::whereDate('created_at', today()->subDay())->count();
        $signupsThisWeek = User::where('created_at', '>=', now()->subDays(7))->count();
        $unreadFeedback = Feedback::whereNull('read_at')->count();

        return [
            Stat::make('Players', number_format(User::count()))
                ->description('Registered accounts')
                ->descriptionIcon(Heroicon::OutlinedUsers),
            Stat::make('Plays today', number_format($playsToday))
                ->description($playsToday >= $playsYesterday ? 'Same or up on yesterday' : 'Down on yesterday')
                ->descriptionIcon($playsToday >= $playsYesterday ? Heroicon::OutlinedArrowTrendingUp : Heroicon::OutlinedArrowTrendingDown)
                ->color($playsToday >= $playsYesterday ? 'success' : 'warning'),
            Stat::make('New signups', number_format($signupsThisWeek))
                ->description('Last 7 days')
                ->descriptionIcon(Heroicon::OutlinedUserPlus),
            Stat::make('Unread feedback', number_format($unreadFeedback))
                ->description($unreadFeedback > 0 ? 'Needs a look' : 'All caught up')
                ->descriptionIcon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color($unreadFeedback > 0 ? 'warning' : 'success'),
        ];
    }
}
