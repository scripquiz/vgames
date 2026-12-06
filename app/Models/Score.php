<?php

namespace App\Models;

use Database\Factories\ScoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['round_id', 'user_id', 'play_session_id', 'score', 'duration_ms', 'payload', 'verified', 'flagged', 'flag_reason'])]
class Score extends Model
{
    /** @use HasFactory<ScoreFactory> */
    use HasFactory, LogsActivity;

    /** Players create scores constantly; only admin edits and deletes are logged. */
    protected static $recordEvents = ['updated', 'deleted'];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'duration_ms' => 'integer',
            'payload' => 'array',
            'verified' => 'boolean',
            'flagged' => 'boolean',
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

    public function playSession(): BelongsTo
    {
        return $this->belongsTo(PlaySession::class);
    }

    /** @param Builder<Score> $query */
    public function scopeCounting(Builder $query): void
    {
        $query->where('flagged', false);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('scores')
            ->logOnly(['score', 'duration_ms', 'flagged', 'flag_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
