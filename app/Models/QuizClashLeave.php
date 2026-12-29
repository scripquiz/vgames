<?php

namespace App\Models;

use Database\Factories\QuizClashLeaveFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A player left the game page (switched tab or app) while a question was open
 * and before answering it. That question then scores 0 for them.
 */
#[Fillable(['quiz_clash_session_id', 'quiz_clash_player_id', 'position'])]
class QuizClashLeave extends Model
{
    /** @use HasFactory<QuizClashLeaveFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<QuizClashPlayer, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(QuizClashPlayer::class, 'quiz_clash_player_id');
    }
}
