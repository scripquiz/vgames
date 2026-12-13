<?php

namespace App\Filament\Widgets;

use App\Models\Game;
use App\Models\Score;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Games ranked by scores submitted in the last 30 days. */
class TopGames extends TableWidget
{
    protected static ?int $sort = 4;

    protected static ?string $heading = 'Top games (30 days)';

    protected int|string|array $columnSpan = 1;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Game::query()
                    ->addSelect(['plays_count' => Score::query()
                        ->selectRaw('count(*)')
                        ->join('rounds', 'rounds.id', '=', 'scores.round_id')
                        ->whereColumn('rounds.game_id', 'games.id')
                        ->where('scores.created_at', '>=', now()->subDays(30)),
                    ])
                    ->orderByDesc('plays_count')
                    ->limit(5)
            )
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('plays_count')->label('Plays')->numeric(),
            ])
            ->paginated(false);
    }
}
