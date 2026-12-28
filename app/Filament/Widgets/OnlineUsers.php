<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Signed-in users who did something in the last few minutes, read from the database session store. Super admins only. */
class OnlineUsers extends Widget
{
    /** A session counts as online when its last request is within this many minutes. */
    public const ACTIVE_MINUTES = 5;

    protected static ?int $sort = 2;

    protected ?string $pollingInterval = '60s';

    protected string $view = 'filament.widgets.online-users';

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 2];

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    /** @return Collection<int, array{user: User, lastActiveAt: Carbon, url: ?string}> */
    public function getOnlineUsers(): Collection
    {
        $lastActivityByUser = $this->activeSessions()
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->selectRaw('user_id, max(last_activity) as last_activity')
            ->pluck('last_activity', 'user_id');

        $canOpenUsers = UserResource::canViewAny();

        return User::query()
            ->whereKey($lastActivityByUser->keys())
            ->get()
            ->map(fn (User $user): array => [
                'user' => $user,
                'lastActiveAt' => Carbon::createFromTimestamp((int) $lastActivityByUser[$user->getKey()]),
                'url' => $canOpenUsers ? UserResource::getUrl('edit', ['record' => $user]) : null,
            ])
            ->sortByDesc('lastActiveAt')
            ->values();
    }

    public function getGuestCount(): int
    {
        return $this->activeSessions()->whereNull('user_id')->count();
    }

    public function getActiveMinutes(): int
    {
        return self::ACTIVE_MINUTES;
    }

    private function activeSessions(): Builder
    {
        return DB::table(config('session.table', 'sessions'))
            ->where('last_activity', '>=', now()->subMinutes(self::ACTIVE_MINUTES)->getTimestamp());
    }
}
