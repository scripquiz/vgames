<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['round_id', 'user_id', 'score_id', 'rank', 'score', 'duration_ms', 'overall_points'])]
class RoundResult extends Model
{
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'score' => 'integer',
            'duration_ms' => 'integer',
            'overall_points' => 'integer',
        ];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
