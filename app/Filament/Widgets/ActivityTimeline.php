<?php

namespace App\Filament\Widgets;

use App\Enums\Role;
use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/** The latest audit-log entries as a timeline, scoped like the Activity log resource. */
class ActivityTimeline extends Widget
{
    protected static ?int $sort = 5;

    protected string $view = 'filament.widgets.activity-timeline';

    protected int|string|array $columnSpan = 'full';

    /** @return Collection<int, Activity> */
    public function getEntries(): Collection
    {
        $query = Activity::query()->with('causer')->latest('id')->limit(8);
        $user = auth()->user();

        if (! $user instanceof User || ! $user->hasRole(Role::SuperAdmin->value)) {
            $query->where('causer_type', (new User)->getMorphClass())
                ->where('causer_id', $user?->getKey() ?? 0);
        }

        return $query->get();
    }
}
