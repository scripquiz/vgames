<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** A site-wide banner for everyone or approved users, optionally scheduled and optionally closable. */
#[Fillable(['title', 'message', 'link_url', 'link_label', 'audience', 'style', 'layout', 'image', 'mobile_image', 'center_text', 'dismissible', 'is_active', 'starts_at', 'ends_at'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    public const EVERYONE = 'everyone';

    public const APPROVED_USERS = 'approved_users';

    public const AUDIENCES = [
        self::EVERYONE => 'Everyone (visitors and signed-in users)',
        self::APPROVED_USERS => 'Approved users only',
    ];

    public const STYLES = ['info' => 'Info', 'warning' => 'Warning', 'success' => 'Success'];

    public const STRIP = 'strip';

    public const HERO = 'hero';

    public const LAYOUTS = [
        self::STRIP => 'Strip (slim text bar)',
        self::HERO => 'Hero (large banner)',
    ];

    private const CACHE_KEY = 'announcements:live:v4';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dismissible' => 'boolean',
            'center_text' => 'boolean',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget(self::CACHE_KEY);

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * Switched on and inside its start/end window.
     *
     * @param  Builder<Announcement>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public static function featureEnabled(): bool
    {
        return (bool) Setting::get('announcements_enabled', true);
    }

    /**
     * Announcements this viewer should see: non-closable first, then newest. The live list is cached for a minute.
     *
     * @return Collection<int, Announcement>
     */
    public static function forViewer(?User $user): Collection
    {
        if (! static::featureEnabled()) {
            return new Collection;
        }

        /** Plain rows are cached, because the cache config does not unserialize objects. */
        $rows = Cache::remember(self::CACHE_KEY, 60, fn () => static::query()->live()->orderBy('dismissible')->orderByDesc('id')->get()->map->getAttributes()->all());

        return static::hydrate($rows)
            ->filter(fn (Announcement $a) => $a->isVisibleTo($user) && $a->isLiveNow())
            ->values();
    }

    public function isHero(): bool
    {
        return $this->layout === self::HERO;
    }

    public function isVisibleTo(?User $user): bool
    {
        return $this->audience === self::EVERYONE || ($user !== null && $user->isApproved());
    }

    /** Re-checks the window, because the cached list can be up to a minute old. */
    public function isLiveNow(): bool
    {
        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->lte(now()))
            && ($this->ends_at === null || $this->ends_at->gt(now()));
    }

    /** Live, Scheduled, Expired or Off, for the admin list. */
    public function statusLabel(): string
    {
        return match (true) {
            ! $this->is_active => 'Off',
            $this->ends_at !== null && $this->ends_at->lte(now()) => 'Expired',
            $this->starts_at !== null && $this->starts_at->gt(now()) => 'Scheduled',
            default => 'Live',
        };
    }

    /** Changes when the content is edited, so people who closed an older version see it again. */
    public function dismissKey(): string
    {
        return $this->id.'-'.$this->updated_at?->timestamp;
    }
}
