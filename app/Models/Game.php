<?php

namespace App\Models;

use App\Enums\PracticeAvailability;
use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use App\Games\Contracts\Verifier;
use App\Services\RoundRanker;
use App\Services\RoundScheduler;
use Carbon\CarbonInterface;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['slug', 'name', 'description', 'active', 'retired', 'practice_availability', 'sort_direction', 'attempts_per_round', 'score_rule', 'counts_towards_overall', 'config', 'verifier'])]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory, LogsActivity;

    /**
     * Games that only run in Live rounds: they have no Practice mode to offer.
     *
     * @var list<string>
     */
    public const LIVE_ONLY_SLUGS = ['tamil-quiz', 'quiz-clash'];

    protected $attributes = [
        'active' => true,
        'retired' => false,
        'practice_availability' => 'always',
        'sort_direction' => 'desc',
        'attempts_per_round' => 1,
        'score_rule' => 'first',
        'counts_towards_overall' => true,
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'retired' => 'boolean',
            'practice_availability' => PracticeAvailability::class,
            'sort_direction' => SortDirection::class,
            'score_rule' => ScoreRule::class,
            'attempts_per_round' => 'integer',
            'counts_towards_overall' => 'boolean',
            'config' => 'array',
        ];
    }

    /** Whether the game has no Practice mode, so it can only be played in Live rounds. */
    public function isLiveOnly(): bool
    {
        return in_array($this->slug, self::LIVE_ONLY_SLUGS, true);
    }

    /**
     * Whether rounds rank whoever solved first (config ranking = first_solve,
     * e.g. Bible Wordle): unsolved plays are not listed and the score is only
     * the number of guesses, used to break ties.
     */
    public function ranksFirstSolve(): bool
    {
        return ($this->config['ranking'] ?? null) === 'first_solve';
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(Round::class);
    }

    public function gameAdmins(): HasMany
    {
        return $this->hasMany(GameAdmin::class);
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'game_admins')->withPivot('permissions')->withTimestamps();
    }

    public function scheduleEntries(): HasMany
    {
        return $this->hasMany(ScheduleEntry::class);
    }

    /**
     * Games that can still be scheduled and played: not retired.
     */
    protected static function booted(): void
    {
        static::saving(function (Game $game): void {
            if ($game->isLiveOnly()) {
                $game->practice_availability = PracticeAvailability::Off;
            }
        });

        // Switching a game on or off changes which future rounds should exist,
        // whether it was done from the edit form or the list toggle.
        static::updated(function (Game $game): void {
            if ($game->wasChanged('active')) {
                app(RoundScheduler::class)->generate();
            }

            if ($game->wasChanged('counts_towards_overall')) {
                app(RoundRanker::class)->reapplyPoints($game);
            }
        });
    }

    public function scopeNotRetired(Builder $query): Builder
    {
        return $query->where('retired', false);
    }

    /**
     * Games switched on and not retired: the only ones players can see or play.
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('active', true)->where('retired', false);
    }

    /** Whether the game is switched on and not retired. */
    public function isEnabled(): bool
    {
        return $this->active && ! $this->retired;
    }

    /** Whether Practice is offered for this game at $now. */
    public function practiceAvailable(CarbonInterface $now): bool
    {
        return $this->practice_availability->isOpen($this->rounds()->liveAt($now)->exists());
    }

    /** The game's verifier, or null if none is configured / the class is invalid. */
    public function verifierInstance(): ?Verifier
    {
        $class = $this->verifier;

        if (! $class || ! class_exists($class) || ! is_subclass_of($class, Verifier::class)) {
            return null;
        }

        return app($class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('games')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
