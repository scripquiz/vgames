<?php

namespace App\Filament\Widgets;

use App\Models\Score;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/** Scores submitted per day over the last 30 days. */
class PlaysChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Plays per day';

    protected ?string $description = 'Scores submitted over the last 30 days';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    /** @return array<string, mixed> */
    protected function getData(): array
    {
        $start = today()->subDays(29);

        $counts = Score::query()
            ->where('created_at', '>=', $start)
            ->get(['created_at'])
            ->countBy(fn (Score $score): string => $score->created_at->toDateString());

        $days = collect(range(0, 29))->map(fn (int $offset): Carbon => $start->copy()->addDays($offset));

        return [
            'datasets' => [
                [
                    'label' => 'Plays',
                    'data' => $days->map(fn (Carbon $day): int => $counts->get($day->toDateString(), 0))->all(),
                    'fill' => true,
                    'tension' => 0.35,
                ],
            ],
            'labels' => $days->map(fn (Carbon $day): string => $day->format('j M'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
