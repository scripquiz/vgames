<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Feedback\FeedbackResource;
use App\Models\Feedback;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** The latest feedback messages, unread first. */
class RecentFeedback extends Widget
{
    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.recent-feedback';

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 2];

    /** @return Collection<int, Feedback> */
    public function getFeedback(): Collection
    {
        return Feedback::query()
            ->with('user')
            ->orderByRaw('read_at is null desc')
            ->latest()
            ->limit(5)
            ->get();
    }

    public function getViewAllUrl(): string
    {
        return FeedbackResource::getUrl('index');
    }
}
