<?php

namespace App\Models;

use App\Games\QuizMarker;
use Database\Factories\QuizQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question. `answer` is server-only: it must never be sent to a player
 * while the round is open (see publicPayload()).
 */
#[Fillable([
    'quiz_id', 'position', 'type', 'question', 'options', 'answer',
    'points_weight', 'time_limit', 'reference', 'explanation',
])]
class QuizQuestion extends Model
{
    /** @use HasFactory<QuizQuestionFactory> */
    use HasFactory;

    public const TRUE_FALSE = 'tf';

    public const SINGLE = 'single';

    public const MULTI = 'multi';

    public const NUMBER = 'number';

    public const MATCH = 'match';

    public const TYPES = [
        self::TRUE_FALSE => 'True / False',
        self::SINGLE => 'Single choice',
        self::MULTI => 'Multiple choice',
        self::NUMBER => 'Number',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'options' => 'array',
            'answer' => 'array',
            'points_weight' => 'float',
            'time_limit' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * Seconds the player has for this question.
     */
    public function secondsAllowed(): int
    {
        return $this->time_limit ?? QuizMarker::defaultSeconds($this->type);
    }

    /**
     * Everything a player may see before the round closes: no answer, no explanation.
     *
     * @return array<string, mixed>
     */
    public function publicPayload(): array
    {
        return [
            'position' => $this->position,
            'type' => $this->type,
            'question' => $this->question,
            'options' => $this->options,
            'seconds' => $this->secondsAllowed(),
            'points' => QuizMarker::basePoints($this),
            'max_bonus' => QuizMarker::maxBonus($this),
        ];
    }

    /**
     * The correct answer as readable text, for answer sheets.
     */
    public function answerText(): string
    {
        $options = $this->options ?? [];

        return match ($this->type) {
            self::TRUE_FALSE => $this->answer === true ? 'True' : ($this->answer === false ? 'False' : '—'),
            self::SINGLE => is_int($this->answer) ? ($options[$this->answer] ?? '—') : '—',
            self::MULTI => is_array($this->answer)
                ? collect($this->answer)->map(fn ($index) => $options[$index] ?? '—')->implode(', ')
                : '—',
            default => (string) ($this->answer ?? '—'),
        };
    }
}
