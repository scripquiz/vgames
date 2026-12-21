<?php

namespace App\Filament\Widgets;

use App\Models\Feedback;
use App\Models\Score;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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

        $playsTrend = $this->dailyCounts(Score::query());
        $signupsTrend = $this->dailyCounts(User::query());

        $stats = [
            Stat::make('Players', number_format(User::count()))
                ->chart($signupsTrend)
                ->description('Registered accounts')
                ->descriptionIcon(Heroicon::OutlinedUsers),
            Stat::make('Plays today', number_format($playsToday))
                ->chart($playsTrend)
                ->description($playsToday >= $playsYesterday ? 'Same or up on yesterday' : 'Down on yesterday')
                ->descriptionIcon($playsToday >= $playsYesterday ? Heroicon::OutlinedArrowTrendingUp : Heroicon::OutlinedArrowTrendingDown)
                ->color($playsToday >= $playsYesterday ? 'success' : 'warning'),
            Stat::make('New signups', number_format($signupsThisWeek))
                ->chart(array_slice($signupsTrend, -7))
                ->description('Last 7 days')
                ->descriptionIcon(Heroicon::OutlinedUserPlus),
        ];

        if (auth()->user()?->isSuperAdmin()) {
            $unreadMessages = Feedback::whereNull('read_at')->count();

            $stats[] = Stat::make('Unread messages', number_format($unreadMessages))
                ->description($unreadMessages > 0 ? 'Needs a look' : 'All caught up')
                ->descriptionIcon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color($unreadMessages > 0 ? 'warning' : 'success');
        }

        return $stats;
    }

    /**
     * Rows created per day over the last 14 days, oldest first.
     *
     * @param  Builder<Model>  $query
     * @return array<int, int>
     */
    private function dailyCounts($query): array
    {
        $start = today()->subDays(13);

        $counts = $query->where('created_at', '>=', $start)
            ->get(['created_at'])
            ->countBy(fn ($row): string => $row->created_at->toDateString());

        return collect(range(0, 13))
            ->map(fn (int $offset): int => $counts->get($start->copy()->addDays($offset)->toDateString(), 0))
            ->all();
    }
}
