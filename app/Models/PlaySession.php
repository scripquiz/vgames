<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One attempt: issued by /api/play/start, consumed once by /api/play/submit. */
#[Fillable(['round_id', 'seed','user_id', 'token_hash', 'started_at', 'submitted_at', 'ip_hash', 'user_agent_hash'])]
#[Hidden(['token_hash'])]
class PlaySession extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function score(): HasOne
    {
        return $this->hasOne(Score::class);
    }
}
