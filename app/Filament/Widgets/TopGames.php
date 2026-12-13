<?php

namespace App\Filament\Widgets;

use App\Models\Game;
use App\Models\Score;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** Games ranked by scores submitted in the last 30 days, with each game's share of plays. */
class TopGames extends Widget
{
    protected static ?int $sort = 4;

    protected string $view = 'filament.widgets.top-games';

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    /** @return Collection<int, array{name: string, plays: int, percentage: int}> */
    public function getGames(): Collection
    {
        $games = Game::query()
            ->addSelect(['plays_count' => Score::query()
                ->selectRaw('count(*)')
                ->join('rounds', 'rounds.id', '=', 'scores.round_id')
                ->whereColumn('rounds.game_id', 'games.id')
                ->where('scores.created_at', '>=', now()->subDays(30)),
            ])
            ->orderByDesc('plays_count')
            ->limit(5)
            ->get();

        $total = (int) $games->sum('plays_count');

        return $games->map(fn (Game $game): array => [
            'name' => (string) $game->name,
            'plays' => (int) $game->plays_count,
            'percentage' => $total > 0 ? (int) round($game->plays_count / $total * 100) : 0,
        ]);
    }
}
