<?php

namespace App\Filament\Support;

use App\Enums\GamePermission;
use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Limits admin screens to the games the signed-in admin manages. */
class GameScope
{
    /**
     * Game ids covered by any of the permissions; null means every game.
     *
     * @return list<int>|null
     */
    public static function ids(GamePermission ...$permissions): ?array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        $ids = [];
        foreach ($permissions as $permission) {
            $managed = $user->managedGameIds($permission);
            if ($managed === null) {
                return null;
            }
            $ids = [...$ids, ...$managed];
        }

        return array_values(array_unique($ids));
    }

    /** @return array<int, string> id => name */
    public static function options(GamePermission ...$permissions): array
    {
        $ids = self::ids(...$permissions);

        return Game::query()
            ->when($ids !== null, fn (Builder $q) => $q->whereIn('id', $ids))
            ->where('retired', false)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public static function apply(Builder $query, string $column, GamePermission ...$permissions): Builder
    {
        $ids = self::ids(...$permissions);

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }
}
