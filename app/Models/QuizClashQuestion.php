<?php

namespace App\Models;

use Database\Factories\QuizClashQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `correct_index` is server-only: it is sent to players only once the round's
 * answer window has closed (see publicPayload() / revealPayload()).
 */
#[Fillable(['quiz_clash_session_id', 'position', 'question', 'options', 'correct_index', 'explanation'])]
class QuizClashQuestion extends Model
{
    /** @use HasFactory<QuizClashQuestionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'options' => 'array',
            'correct_index' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<QuizClashSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(QuizClashSession::class, 'quiz_clash_session_id');
    }

    /**
     * @return array{position: int, question: string, options: array<int, string>}
     */
    public function publicPayload(): array
    {
        return [
            'position' => $this->position,
            'question' => $this->question,
            'options' => array_values($this->options ?? []),
        ];
    }

    /**
     * @return array{correct_index: int, explanation: ?string}
     */
    public function revealPayload(): array
    {
        return [
            'correct_index' => $this->correct_index,
            'explanation' => $this->explanation,
        ];
    }
}
