<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Key/value site settings (JSON values), cached forever and cleared on write. */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = Cache::rememberForever("setting:{$key}", fn () => static::query()->where('key', $key)->first()?->value);

        return $value ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget("setting:{$key}");
    }

    /** @return list<int> */
    public static function rankPoints(): array
    {
        return array_values(array_map('intval', static::get('rank_points', config('vgames.rank_points'))));
    }

    public static function rankPointsOther(): int
    {
        return (int) static::get('rank_points_other', config('vgames.rank_points_other'));
    }
}
