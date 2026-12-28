<?php

namespace App\Models;

use Database\Factories\QuizClashAnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['quiz_clash_session_id', 'quiz_clash_player_id', 'position', 'choice', 'sequence', 'response_ms', 'points'])]
class QuizClashAnswer extends Model
{
    /** @use HasFactory<QuizClashAnswerFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'choice' => 'integer',
            'sequence' => 'array',
            'response_ms' => 'integer',
            'points' => 'integer',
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
