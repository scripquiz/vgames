<?php

namespace App\Models;

use App\Enums\QuizClashStatus;
use Database\Factories\QuizClashSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * One scheduled live game. Only `starts_at` drives the game: every phase is
 * derived from the clock (see App\Support\QuizClashPhase).
 */
#[Fillable([
    'title', 'starts_at', 'status', 'max_players', 'question_seconds', 'result_seconds', 'finished_at', 'music_path', 'end_music_path',
])]
class QuizClashSession extends Model
{
    /** @use HasFactory<QuizClashSessionFactory> */
    use HasFactory;

    public const MIN_QUESTIONS = 5;

    public const MAX_QUESTIONS = 10;

    public const LOBBY_MINUTES = 5;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'finished_at' => 'datetime',
            'hidden_at' => 'datetime',
            'status' => QuizClashStatus::class,
            'max_players' => 'integer',
            'question_seconds' => 'integer',
            'result_seconds' => 'integer',
        ];
    }

    /**
     * @return HasMany<QuizClashQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizClashQuestion::class)->orderBy('position');
    }

    /**
     * @return HasMany<QuizClashPlayer, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(QuizClashPlayer::class);
    }

    /**
     * @return HasMany<QuizClashAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(QuizClashAnswer::class);
    }

    /**
     * @return HasMany<QuizClashLeave, $this>
     */
    public function leaves(): HasMany
    {
        return $this->hasMany(QuizClashLeave::class);
    }

    public function cycleSeconds(): int
    {
        return $this->question_seconds + $this->result_seconds;
    }

    public function totalSeconds(): int
    {
        return $this->questionCount() * $this->cycleSeconds();
    }

    /**
     * How many questions this game plays. Uses a loaded count or relation when
     * present; a game with no questions yet counts as the minimum.
     */
    public function questionCount(): int
    {
        $count = match (true) {
            $this->relationLoaded('questions') => $this->questions->count(),
            isset($this->attributes['questions_count']) => (int) $this->attributes['questions_count'],
            default => $this->questions()->count(),
        };

        return $count > 0 ? $count : self::MIN_QUESTIONS;
    }

    public function musicUrl(): ?string
    {
        return $this->publicAudioUrl($this->music_path);
    }

    public function endMusicUrl(): ?string
    {
        return $this->publicAudioUrl($this->end_music_path);
    }

    private function publicAudioUrl(?string $path): ?string
    {
        if (blank($path) || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * Copies the settings, music paths (shared files) and questions into a new
     * scheduled game. Players, answers and results are not copied.
     */
    public function duplicate(string $title, Carbon|string $startsAt): self
    {
        return DB::transaction(function () use ($title, $startsAt): self {
            $copy = self::create([
                ...$this->only(['max_players', 'question_seconds', 'result_seconds', 'music_path', 'end_music_path']),
                'title' => $title,
                'starts_at' => $startsAt,
                'status' => QuizClashStatus::Scheduled,
            ]);

            foreach ($this->questions as $question) {
                $copy->questions()->create($question->only(['position', 'type', 'question', 'options', 'correct_index', 'explanation']));
            }

            return $copy;
        });
    }

    public function lobbyOpensAt(): Carbon
    {
        return $this->starts_at->copy()->subMinutes(self::LOBBY_MINUTES);
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addSeconds($this->totalSeconds());
    }
}
