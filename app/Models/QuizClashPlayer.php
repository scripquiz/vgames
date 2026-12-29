<?php

namespace App\Models;

use Database\Factories\QuizClashPlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A user's seat in one session. `total_ms` is the summed response time of
 * correct answers only, used as the first tie-break after score.
 */
#[Fillable(['quiz_clash_session_id', 'user_id', 'score', 'total_ms', 'joined_at', 'rank'])]
class QuizClashPlayer extends Model
{
    /** @use HasFactory<QuizClashPlayerFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'total_ms' => 'integer',
            'rank' => 'integer',
            'joined_at' => 'datetime:Y-m-d H:i:s.v',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
}
