<?php

namespace App\Models;

use App\Enums\RoundStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\RoundFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['game_id', 'play_date', 'seed', 'puzzle_id', 'starts_at', 'ends_at', 'leaderboard_until', 'finalized_at', 'hidden_at'])]
class Round extends Model
{
    /** @use HasFactory<RoundFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'play_date' => 'date:Y-m-d',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'leaderboard_until' => 'datetime',
            'finalized_at' => 'datetime',
            'hidden_at' => 'datetime',
            'puzzle_id' => 'integer',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function playSessions(): HasMany
    {
        return $this->hasMany(PlaySession::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(RoundResult::class);
    }

    /** State derived from the clock, so a late cron never opens or closes a round. */
    public function state(?CarbonInterface $at = null): RoundStatus
    {
        $at ??= now();

        return match (true) {
            $at->lt($this->starts_at) => RoundStatus::Scheduled,
            $at->lt($this->ends_at) => RoundStatus::Live,
            $this->finalized_at !== null => RoundStatus::Finalized,
            default => RoundStatus::Ended,
        };
    }

    public function isLive(?CarbonInterface $at = null): bool
    {
        return $this->state($at) === RoundStatus::Live;
    }

    /** Leaderboard is public from the round's end until the game's next round starts. */
    public function leaderboardVisible(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $at->gte($this->ends_at)
            && ($this->leaderboard_until === null || $at->lt($this->leaderboard_until));
    }

    /** Rounds starting within a week get a countdown; later ones show their date. */
    public function showsCountdown(): bool
    {
        return $this->starts_at <= now()->addWeek();
    }

    /** @param Builder<Round> $query */
    public function scopeLiveAt(Builder $query, ?CarbonInterface $at = null): void
    {
        // Query bindings are formatted without converting the zone, and the columns hold UTC.
        $at = CarbonImmutable::instance($at ?? now())->utc();
        $query->where('starts_at', '<=', $at)->where('ends_at', '>', $at);
    }

    public function leaderboardCacheKey(): string
    {
        return "leaderboard:round:{$this->id}";
    }

    /**
     * Rounds currently in one state: the query form of state().
     *
     * @param  Builder<Round>  $query
     */
    public function scopeInState(Builder $query, RoundStatus $state): void
    {
        $now = now()->utc();

        match ($state) {
            RoundStatus::Scheduled => $query->where('starts_at', '>', $now),
            RoundStatus::Live => $query->where('starts_at', '<=', $now)->where('ends_at', '>', $now),
            RoundStatus::Ended => $query->where('ends_at', '<=', $now)->whereNull('finalized_at'),
            RoundStatus::Finalized => $query->where('ends_at', '<=', $now)->whereNotNull('finalized_at'),
        };
    }
}
